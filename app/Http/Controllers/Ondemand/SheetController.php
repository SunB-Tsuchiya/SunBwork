<?php

namespace App\Http\Controllers\Ondemand;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Ondemand\Concerns\AuthorizesOndemand;
use App\Models\Department;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandPriceSetting;
use App\Models\Ondemand\OndemandSettlement;
use App\Models\Ondemand\OndemandSheet;
use App\Services\Ondemand\JobCatalog;
use App\Services\Ondemand\PriceBook;
use App\Services\Ondemand\PriceMaster;
use App\Services\Ondemand\SeriesKey;
use App\Services\Ondemand\Access;
use Illuminate\Http\Request;

/**
 * オンデマンドの見積書。画面はサンエー版の見積シートを写して、使わない項目を除いたもの(resources/ondemand)。
 * 区分は、取り込んだ明細の「分類」から作る。
 */
class SheetController extends Controller
{
    use AuthorizesOndemand;

    private const COMPANY = [
        'name' => '株式会社サン・ブレーン',
        'address' => '〒114-0014　東京都北区田端6-1-1田端ASUKAタワー17階',
        'tel' => 'Tel: 03-3823-3164　Fax: 03-3823-3165',
    ];

    private const SECTIONS = 6; // 区分にする分類の数。残りは「その他」にまとめる

    private const OTHER = 'その他';

    private const ORDER_KEY = "COALESCE(order_number, CONCAT('row', source_row_number))";

    public function __construct(private JobCatalog $catalog, private PriceBook $book) {}

    /** ほかの画面と同じレイアウトの入口。見積書はここから別のタブで開く */
    public function dashboard(Request $request)
    {
        $user = $request->user();
        $companyId = $this->ondemandViewCompanyId($user);

        return inertia('Ondemand/Dashboard', [
            'user' => $user->load('department'),
            'departments' => Department::where('company_id', $companyId)->orderBy('sort_order')->get(['id', 'name']),
            // 在席ボードは、自分の部署がオンデマンドならそこ、違えばオンデマンドの部署を開く
            'boardDepartmentId' => Department::where('company_id', $companyId)->ondemand()
                ->orderByRaw('id = ? DESC', [(int) $user->department_id])->orderBy('id')->value('id'),
        ]);
    }

    public function sheet(Request $request)
    {
        $companyId = $this->ondemandViewCompanyId($request->user());
        $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR;
        $head = '<meta name="csrf-token" content="'.e(csrf_token()).'">'
            .'<script>window.OD = '.json_encode($this->options($companyId) + ['person' => $request->user()->name, 'paperMonths' => OndemandPriceSetting::paperMonths($companyId)], $flags).';</script>';
        $html = str_replace('</head>', $head.'</head>', file_get_contents(resource_path('ondemand/sheet.html')));
        if (Access::level($request->user()) !== Access::MANAGE) {
            $html = $this->readonly($html);
        }

        return response($html)->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'no-store');
    }

    /** 閲覧だけの人の見積シート: 会話と変更の操作を出さず、用紙は触れないようにする */
    private function readonly(string $html): string
    {
        $style = '<style>#reset,#similarBtn,#saveBtn,#refresh,.bar a[href="clients"],.chat{display:none !important}</style>';
        $note = '<script>document.getElementById("paper").inert = true; document.getElementById("status").textContent = "閲覧のみ";</script>';

        return str_replace(
            ['</head>', '<script src="chat.js"></script>', '</body>'],
            [$style.'</head>', '', $note.'</body>'],
            $html
        );
    }

    public function script(Request $request, string $script)
    {
        $this->ondemandViewCompanyId($request->user());

        return response(file_get_contents(resource_path('ondemand/'.basename($script))))
            ->header('Content-Type', 'text/javascript; charset=utf-8')->header('Cache-Control', 'no-store');
    }

    /** 画面の選択肢 */
    public function options(int $companyId): array
    {
        $works = OndemandHistoryLine::query()->active($companyId)->toBase()->whereNotNull('item_name')
            ->selectRaw('category, item_name, format_size, COUNT(*) as n')
            ->groupBy('category', 'item_name', 'format_size')
            ->orderByDesc('n')->get();

        $top = $works->filter(fn ($w) => (string) $w->category !== '')
            ->groupBy('category')->map->sum('n')->sortDesc()->keys()->take(self::SECTIONS)->map(fn ($c) => (string) $c)->all();

        $sections = array_fill_keys([...$top, self::OTHER], []);
        $categoryOf = [];
        foreach ($works->groupBy('item_name')->sortByDesc(fn ($list) => $list->sum('n')) as $item => $list) {
            $category = (string) $list->first()->category;
            $categoryOf[$item] = $category;
            $sections[in_array($category, $top, true) ? $category : self::OTHER][] = (string) $item;
        }

        $parts = [];
        OndemandHistoryLine::query()->active($companyId)->toBase()->whereNotNull('part_name')->whereNotNull('item_name')
            ->select('item_name', 'part_name')->groupBy('item_name', 'part_name')->orderByRaw('COUNT(*) DESC')->get()
            ->each(function ($row) use (&$parts) {
                $parts[$row->item_name][] = (string) $row->part_name;
            });

        return [
            'company' => self::COMPANY,
            'sections' => array_values(array_filter(array_map(
                fn ($label, $items) => ['label' => (string) $label, 'items' => $items],
                array_keys($sections), $sections
            ), fn ($s) => $s['items'] !== [])),
            'categoryOf' => (object) $categoryOf,
            'works' => $works->map(fn ($w) => [(string) $w->item_name, (string) $w->format_size, (int) $w->n])->values(),
            'parts' => (object) $parts,
            // 得意先の候補は、過去の実績(正本)だけから出す
            'clients' => array_column($this->catalog->clients($companyId), 'name'),
        ];
    }

    /**
     * 得意先の過去の受注から、よく入る区分・項目と、仕様(備考)の候補を返す。
     * 案件名が近い受注があれば、割合はその受注だけで数える。
     */
    public function suggest(Request $request)
    {
        $companyId = $this->ondemandViewCompanyId($request->user());
        $names = $this->clientNames($companyId, (string) $request->query('client', ''));
        $title = mb_substr((string) $request->query('title', ''), 0, 200);

        $lines = OndemandHistoryLine::query()->active($companyId)->toBase()
            ->when($names !== [], fn ($q) => $q->whereIn('client_name', $names))
            ->whereNotNull('item_name')
            ->selectRaw('source_year, '.self::ORDER_KEY.' as order_key, product_name, category, item_name, remarks')
            ->orderByDesc('plate_date')->get();

        $orders = $lines->groupBy(fn ($l) => $l->source_year.'|'.$l->order_key);
        $near = $names === [] ? collect() : $orders->filter(fn ($list) => $this->sameJob($title, (string) $list->first()->product_name));
        $target = $near->isNotEmpty() ? $near : $orders;
        $total = $target->count();
        $share = fn (string $column) => (object) $target->flatMap(fn ($list) => $list->pluck($column)->unique())
            ->filter()->countBy()->map(fn ($n) => round($n / $total, 4))->all();

        // 仕様の候補は、この得意先の過去の内容だけ(ほかの得意先の内容は出さない)
        $specs = $names === [] ? [] : $lines->filter(fn ($l) => (string) $l->remarks !== '')->groupBy('item_name')
            ->map(fn ($list) => $list->pluck('remarks')->countBy()->sortDesc()->keys()->take(15)->map(fn ($v) => (string) $v)->all())->all();

        return response()->json([
            'basis' => match (true) {
                $near->isNotEmpty() => "案件名が近い過去{$total}件の受注から出しています。",
                $names !== [] => "この得意先の過去{$total}件の受注から出しています。",
                default => "全部の受注{$total}件から出しています。",
            },
            'categories' => $share('category'),
            'items' => $share('item_name'),
            'specs' => (object) $specs,
        ]);
    }

    /** 案件名が近いか(年・季節・回数の表記を除いて、一方がもう一方を含む) */
    private function sameJob(string $title, string $product): bool
    {
        $a = SeriesKey::product($title, 'case');
        $b = SeriesKey::product($product, 'case');

        return mb_strlen($a) >= 2 && mb_strlen($b) >= 2 && (str_contains($a, $b) || str_contains($b, $a));
    }

    public function prices(Request $request)
    {
        [$companyId, $input, $names] = $this->priceInput($request, ['rows' => ['required', 'array', 'max:200'], 'rows.*' => ['array']]);

        return response()->json($this->lookup($companyId, array_map($this->row(...), array_values($input['rows'])), $names, $input));
    }

    public function basis(Request $request)
    {
        [$companyId, $input, $names] = $this->priceInput($request, ['row' => ['required', 'array']]);

        return response()->json($this->lookup($companyId, [$this->row($input['row'])], $names, $input)[0]);
    }

    /** 過去の実績から引いた結果に、確認済みの単価マスターを添える */
    private function lookup(int $companyId, array $rows, array $names, array $input): array
    {
        $found = $this->book->lookup($companyId, $rows, $names, [], $input['as_of'] ?? null);

        return app(PriceMaster::class)->apply($companyId, $rows, $found, $input['client'] ?? null, $input['as_of'] ?? null);
    }

    private function priceInput(Request $request, array $rules): array
    {
        $companyId = $this->ondemandViewCompanyId($request->user());
        $input = $request->validate($rules + ['as_of' => ['nullable', 'date_format:Y-m-d'], 'client' => ['nullable', 'string', 'max:255']]);

        return [$companyId, $input, $this->clientNames($companyId, (string) ($input['client'] ?? ''))];
    }

    // 画面から来る行の値は、文字か数だけにする
    private function row(array $row): array
    {
        return array_map(fn ($v) => is_scalar($v) ? mb_substr((string) $v, 0, 500) : '',
            array_intersect_key($row, array_flip(['category', 'item_name', 'part_name', 'format_size', 'quantity'])));
    }

    /** 得意先名の表記ゆれ(全角・半角など)をまとめる。過去にない名前は空 */
    private function clientNames(int $companyId, string $name): array
    {
        return trim($name) === '' ? [] : ($this->catalog->client($companyId, $this->catalog->clientHash($name))['names'] ?? []);
    }

    // ---- 似た過去の仕事 ----

    public function similar(Request $request)
    {
        $companyId = $this->ondemandViewCompanyId($request->user());
        $text = fn (string $key): string => trim(mb_substr((string) $request->query($key, ''), 0, 100));
        $names = $this->clientNames($companyId, $text('client'));
        $words = preg_split('/[\s　]+/u', $text('q'), -1, PREG_SPLIT_NO_EMPTY);

        $query = OndemandHistoryLine::query()->active($companyId)->toBase()
            ->selectRaw('MIN(id) as ref, MAX(client_name) as client, MAX(product_name) as product, MAX(plate_date) as date, '
                .'SUM(line_amount) as total, COUNT(*) as line_count')
            ->groupByRaw('source_year, '.self::ORDER_KEY)
            ->havingRaw('SUM(line_amount) > 0')
            ->orderByDesc('date')->orderByDesc('ref');
        if ($text('client') !== '') {
            $query->whereIn('client_name', $names);
        }
        foreach ($words as $word) {
            $query->where('product_name', 'like', '%'.addcslashes($word, '%_\\').'%');
        }
        if ($text('size') !== '') {
            $query->havingRaw('SUM(format_size = ?) > 0', [$text('size')]);
        }

        $title = $text('title');

        return response()->json($query->get()->map(fn ($o) => [
            'id' => (int) $o->ref, 'date' => substr((string) $o->date, 0, 10), 'client' => (string) $o->client,
            'title' => (string) $o->product, 'total' => (float) $o->total, 'rows' => (int) $o->line_count,
            'match' => $title !== '' && $this->sameJob($title, (string) $o->product),
        ])->sortByDesc('match')->take(50)->values());
    }

    public function past(Request $request, int $id)
    {
        $companyId = $this->ondemandViewCompanyId($request->user());
        $first = OndemandHistoryLine::query()->active($companyId)->findOrFail($id);
        $lines = $this->catalog->lines($companyId, [
            'source_year' => $first->source_year,
            'order_key' => $first->order_number ?? 'row'.$first->source_row_number,
        ]);

        return response()->json([
            'date' => $first->plate_date?->format('Y-m-d') ?? '',
            'client' => (string) $first->client_name,
            'title' => (string) $first->product_name,
            'memo' => app(\App\Services\Ondemand\PastSearch::class)->noteForLine($companyId, $first),
            'lines' => $lines->map(fn (OndemandHistoryLine $l) => [
                'category' => (string) $l->category,
                'name' => (string) $l->item_name,
                'part' => (string) $l->part_name,
                'size' => (string) $l->format_size,
                'colors' => $l->color_count === null ? '' : (string) (float) $l->color_count,
                'qty' => $l->quantity === null ? '' : (string) (float) $l->quantity,
                'price' => (float) $l->unit_price,
                'amount' => (float) $l->line_amount,
                'note' => (string) $l->remarks,
            ])->values(),
        ]);
    }

    // ---- 見積の保存 ----
    // 画面の内容は、入力の整形(空文字を null にする等)を通さず、送られた本文のまま保存する。

    public function savedList(Request $request)
    {
        $settled = OndemandSettlement::where('company_id', $this->ondemandViewCompanyId($request->user()))->pluck('confirmed', 'sheet_id');

        return response()->json($this->saved($request)->orderByDesc('updated_at')->limit(1000)->get()
            ->map(function (OndemandSheet $row) use ($settled) {
                $meta = json_decode($row->meta, true) ?: [];
                $text = fn (string $key): string => is_scalar($meta[$key] ?? null) ? (string) $meta[$key] : '';

                return ['id' => $row->code, 'saved_at' => $row->updated_at->format('Y-m-d H:i'), 'client' => $text('client'),
                    'title' => $text('title'), 'copies' => $text('copies'), 'total' => $text('total'),
                    'settled' => $settled->has($row->id) ? ($settled[$row->id] ? '確定' : '下書き') : ''];
            }));
    }

    public function savedShow(Request $request, string $id)
    {
        $row = $this->saved($request)->where('code', $id)->first();
        if (! $row) {
            return response()->json(['error' => '保存した見積が見つかりません'], 404);
        }

        return response('{"model":'.$row->model.'}')->header('Content-Type', 'application/json; charset=utf-8')->header('Cache-Control', 'no-store');
    }

    public function save(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $raw = $request->getContent();
        $body = strlen($raw) <= 500_000 ? json_decode($raw) : null; // オブジェクトのまま扱う({} が [] にならないように)
        if (! is_object($body) || ! is_object($body->meta ?? null) || ! is_object($body->model ?? null)) {
            return response()->json(['error' => '入力を確認してください(大きすぎるか、形が違います)'], 400);
        }
        $code = is_string($body->id ?? null) && $body->id !== '' ? $body->id : now()->format('Ymd-His').'-'.bin2hex(random_bytes(2));
        if (! preg_match('/^\d{8}-\d{6}-[0-9a-f]{4}$/D', $code)) {
            return response()->json(['error' => '見積の番号が正しくありません'], 400);
        }
        // 別の会社の番号は上書きできない
        abort_if(OndemandSheet::where('code', $code)->where('company_id', '!=', $companyId)->exists(), 403);

        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;
        OndemandSheet::updateOrCreate(['code' => $code, 'company_id' => $companyId], [
            'user_id' => $request->user()->id,
            'meta' => json_encode($body->meta, $flags),
            'model' => json_encode($body->model, $flags),
        ])->touch();

        return response()->json(['id' => $code]);
    }

    public function delete(Request $request)
    {
        $this->ondemandCompanyId($request->user());
        $body = json_decode($request->getContent(), true);
        $sheet = $this->saved($request)->where('code', (string) ($body['id'] ?? ''))->first();
        // 精算がある見積は、理由の記録が消えないように残す
        if ($sheet && OndemandSettlement::where('sheet_id', $sheet->id)->exists()) {
            return response()->json(['error' => '精算がある見積は削除できません'], 409);
        }
        $sheet?->delete();

        return response()->json((object) []);
    }

    private function saved(Request $request)
    {
        return OndemandSheet::where('company_id', $this->ondemandViewCompanyId($request->user()));
    }
}
