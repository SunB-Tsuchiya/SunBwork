<?php

namespace App\Http\Controllers\Ondemand;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Ondemand\Concerns\AuthorizesOndemand;
use App\Models\Ondemand\OndemandEstimate;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Services\Ondemand\EstimateForm;
use App\Services\Ondemand\JobCatalog;
use App\Services\Ondemand\PriceBook;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** オンデマンドの見積書 */
class EstimateController extends Controller
{
    use AuthorizesOndemand;

    private const TAX_RATE = 10; // %

    public function __construct(private JobCatalog $catalog) {}

    public function create(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());

        // 過去の案件の画面から「この回で見積書を作る」で来たとき
        $draft = null;
        if ($request->filled(['client', 'job'])) {
            $draft = $this->draftData($companyId, (string) $request->query('client'), (string) $request->query('job'), (int) $request->query('base'));
        }

        return $this->sheet($request, $companyId, null, $draft);
    }

    public function edit(Request $request, int $estimate)
    {
        $companyId = $this->ondemandCompanyId($request->user());

        return $this->sheet($request, $companyId, $this->find($companyId, $estimate)->load('lines'), null);
    }

    public function index(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());

        return Inertia::render('Ondemand/Estimates/Index', [
            'estimates' => OndemandEstimate::where('company_id', $companyId)->orderByDesc('updated_at')->limit(500)
                ->get(['id', 'estimate_date', 'client_name', 'product_name', 'copies', 'person', 'total', 'tax']),
        ]);
    }

    public function store(Request $request)
    {
        return $this->persist($request, $this->ondemandCompanyId($request->user()), new OndemandEstimate);
    }

    public function update(Request $request, int $estimate)
    {
        $companyId = $this->ondemandCompanyId($request->user());

        return $this->persist($request, $companyId, $this->find($companyId, $estimate));
    }

    public function destroy(Request $request, int $estimate)
    {
        $this->find($this->ondemandCompanyId($request->user()), $estimate)->delete();

        return to_route('ondemand.estimates.index')->with('success', '見積を削除しました。');
    }

    public function print(Request $request, int $estimate, EstimateForm $form)
    {
        $estimate = $this->find($this->ondemandCompanyId($request->user()), $estimate)->load('lines');
        return view('ondemand.estimate_print', [
            'estimate' => $estimate,
            'sections' => $form->sections($estimate),
            'taxFree' => $form->taxFree($estimate),
            'taxRate' => self::TAX_RATE,
            'date' => $form->date($estimate),
            'addressee' => $form->addressee($estimate),
            'company' => EstimateForm::COMPANY,
            'address' => EstimateForm::ADDRESS,
            'tel' => EstimateForm::TEL,
        ]);
    }

    /** 見積書を Excel で出力する */
    public function excel(Request $request, int $estimate, EstimateForm $form)
    {
        $estimate = $this->find($this->ondemandCompanyId($request->user()), $estimate)->load('lines');
        $book = $form->spreadsheet($estimate);
        // ファイル名に使えない文字は除く
        $name = preg_replace('/[\\\/:*?"<>|\x00-\x1F]/u', '', '御見積書_'.$estimate->client_name.'_'.$estimate->estimate_date?->format('Ymd'));

        return response()->streamDownload(fn () => (new Xlsx($book))->save('php://output'), $name.'.xlsx');
    }

    /** 単価の問い合わせ */
    public function prices(Request $request, PriceBook $book)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $input = $request->validate([
            'client_name' => ['nullable', 'string', 'max:255'],
            'rows' => ['required', 'array', 'max:200'],
            'rows.*.category' => ['nullable', 'string', 'max:100'],
            'rows.*.item_name' => ['nullable', 'string', 'max:191'],
            'rows.*.part_name' => ['nullable', 'string', 'max:500'],
            'rows.*.format_size' => ['nullable', 'string', 'max:100'],
            'rows.*.color_count' => ['nullable', 'numeric'],
        ]);

        $names = filled($input['client_name'] ?? null)
            ? ($this->catalog->client($companyId, $this->catalog->clientHash($input['client_name']))['names'] ?? [])
            : [];

        return response()->json($book->lookup($companyId, array_values($input['rows']), $names));
    }

    /** 過去の仕事を選ぶための一覧 */
    public function pastClients(Request $request)
    {
        return response()->json($this->catalog->clients($this->ondemandCompanyId($request->user())));
    }

    public function pastJobs(Request $request, string $client)
    {
        $data = $this->catalog->client($this->ondemandCompanyId($request->user()), $client);
        abort_unless($data, 404);

        $orders = collect($data['orders'])->groupBy('job');

        return response()->json(array_map(fn ($job) => [
            'id' => $job['id'],
            'name' => $job['name'],
            'orders' => $orders[$job['id']]->reverse()->map(
                fn ($o) => ['ref' => $o['ref'], 'date' => $o['date'], 'slot' => $o['slot'], 'product' => $o['product'], 'total' => $o['total']]
            )->values(),
        ], $this->catalog->jobs($data['orders'])));
    }

    public function draft(Request $request, string $client, string $job)
    {
        $companyId = $this->ondemandCompanyId($request->user());

        return response()->json($this->draftData($companyId, $client, $job, (int) $request->query('base')));
    }

    /** 過去の受注の明細に直近の単価を付けて、見積の下書きにする */
    private function draftData(int $companyId, string $client, string $job, int $baseRef): array
    {
        $data = $this->catalog->client($companyId, $client);
        abort_unless($data, 404);
        $orders = array_values(array_filter($data['orders'], fn ($o) => $o['job'] === $job));
        abort_if($orders === [], 404);
        $base = collect($orders)->firstWhere('ref', $baseRef) ?? end($orders);

        $lines = array_map(fn (array $line) => [
            'category' => $line['category'],
            'item_name' => $line['item_name'],
            'part_name' => $line['part_name'],
            'format_size' => $line['format_size'],
            'color_count' => $line['color_count'],
            'quantity' => $line['quantity'],
            'unit_price' => $line['unit_price'],
            // 0円だった行は、金額を0にして知らせる（入力の誤りのことがある）
            'amount_override' => $line['base_amount'] == 0.0 ? 0 : null,
            'note' => $line['remarks'],
            'manual' => false,
            'price_source' => $line['price_source'],
            'price_date' => $line['price_date'],
        ], $this->catalog->trial($companyId, $data, $orders, $base));

        return ['client_name' => $data['name'], 'product_name' => $base['product'], 'lines' => $lines];
    }

    private function sheet(Request $request, int $companyId, ?OndemandEstimate $estimate, ?array $draft)
    {
        $lines = fn () => OndemandHistoryLine::query()->active($companyId)->toBase();

        return Inertia::render('Ondemand/Estimates/Sheet', [
            'estimate' => $estimate,
            'draft' => $draft,
            'taxRate' => self::TAX_RATE,
            'today' => now()->toDateString(),
            'person' => $request->user()->name,
            'options' => [
                // 分類・項目・判型・色数の組み合わせ（多い順）
                'works' => $lines()->whereNotNull('item_name')
                    ->selectRaw('category, item_name, format_size, color_count, COUNT(*) as n')
                    ->groupBy('category', 'item_name', 'format_size', 'color_count')
                    ->orderByDesc('n')->get(),
                // 項目ごとの部品名（多い順）
                'parts' => $lines()->whereNotNull('part_name')->whereNotNull('item_name')
                    ->select('item_name', 'part_name')->groupBy('item_name', 'part_name')->orderByRaw('COUNT(*) DESC')->get(),
                'clients' => array_column($this->catalog->clients($companyId), 'name'),
            ],
        ]);
    }

    private function find(int $companyId, int $id): OndemandEstimate
    {
        return OndemandEstimate::where('company_id', $companyId)->findOrFail($id);
    }

    private function persist(Request $request, int $companyId, OndemandEstimate $estimate)
    {
        $input = $request->validate([
            'estimate_date' => ['required', 'date_format:Y-m-d'],
            'client_name' => ['nullable', 'string', 'max:255'],
            'contact' => ['nullable', 'string', 'max:100'],
            'product_name' => ['nullable', 'string', 'max:500'],
            'copies' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'size_label' => ['nullable', 'string', 'max:100'],
            'color_label' => ['nullable', 'string', 'max:100'],
            'rough' => ['boolean'],
            'person' => ['nullable', 'string', 'max:100'],
            'memo' => ['nullable', 'string', 'max:2000'],
            'adjustment' => ['nullable', 'integer', 'between:-1000000000,1000000000'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.label' => ['nullable', 'string', 'max:500'],
            'lines.*.tax_free' => ['boolean'],
            'lines.*.category' => ['nullable', 'string', 'max:100'],
            'lines.*.item_name' => ['nullable', 'string', 'max:191'],
            'lines.*.part_name' => ['nullable', 'string', 'max:500'],
            'lines.*.format_size' => ['nullable', 'string', 'max:100'],
            'lines.*.color_count' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.quantity' => ['nullable', 'numeric', 'between:0,100000000'],
            'lines.*.unit_price' => ['nullable', 'numeric', 'between:0,100000000'],
            'lines.*.amount_override' => ['nullable', 'integer', 'between:-1000000000,1000000000'],
            'lines.*.note' => ['nullable', 'string', 'max:500'],
            'lines.*.manual' => ['boolean'],
            'lines.*.price_source' => ['nullable', 'in:job,client,all'],
            'lines.*.price_date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        // 金額と合計は、サーバーで計算し直す
        $lines = [];
        foreach (array_values($input['lines']) as $position => $line) {
            $line['position'] = $position;
            $line['amount'] = (int) ($line['amount_override']
                ?? round((float) ($line['quantity'] ?? 0) * (float) ($line['unit_price'] ?? 0)));
            $lines[] = $line;
        }
        $subtotal = array_sum(array_column($lines, 'amount'));
        $adjustment = (int) ($input['adjustment'] ?? 0);
        $total = $subtotal + $adjustment;
        $taxFree = array_sum(array_map(fn ($line) => ($line['tax_free'] ?? false) ? $line['amount'] : 0, $lines));

        DB::transaction(function () use ($request, $companyId, $estimate, $input, $lines, $subtotal, $adjustment, $total, $taxFree) {
            $estimate->fill(array_diff_key($input, ['lines' => true]) + ['user_id' => $request->user()->id]);
            $estimate->fill([
                'company_id' => $companyId, 'subtotal' => $subtotal, 'adjustment' => $adjustment,
                'total' => $total, 'tax' => (int) round(max(0, $total - $taxFree) * self::TAX_RATE / 100),
            ])->save();
            $estimate->lines()->delete();
            $estimate->lines()->createMany($lines);
        });

        return to_route('ondemand.estimates.edit', $estimate->id)->with('success', '保存しました。');
    }
}
