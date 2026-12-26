<?php

namespace App\Http\Controllers\Ondemand;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Ondemand\Concerns\AuthorizesOndemand;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandSheet;
use App\Services\Ondemand\JobCatalog;
use App\Services\Ondemand\PriceBook;
use Illuminate\Http\Request;
use Inertia\Inertia;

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

    public function dashboard(Request $request)
    {
        $this->ondemandCompanyId($request->user());
        // 画面はInertiaではないので、ページごと移動させる
        return Inertia::location(route('ondemand.sheet'));
    }

    public function sheet(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR;
        $head = '<meta name="csrf-token" content="'.e(csrf_token()).'">'
            .'<script>window.OD = '.json_encode($this->options($companyId) + ['person' => $request->user()->name], $flags).';</script>';
        $html = str_replace('</head>', $head.'</head>', file_get_contents(resource_path('ondemand/sheet.html')));

        return response($html)->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'no-store');
    }

    public function script(Request $request, string $script)
    {
        $this->ondemandCompanyId($request->user());

        return response(file_get_contents(resource_path('ondemand/'.basename($script))))
            ->header('Content-Type', 'text/javascript; charset=utf-8')->header('Cache-Control', 'no-store');
    }

    /** 画面の選択肢 */
    private function options(int $companyId): array
    {
        $works = OndemandHistoryLine::query()->active($companyId)->toBase()->whereNotNull('item_name')
            ->selectRaw('category, item_name, format_size, color_count, COUNT(*) as n')
            ->groupBy('category', 'item_name', 'format_size', 'color_count')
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

        // 出荷の項目は、過去の備考を宛先の候補にする(専用の列がないため)
        $destinations = [];
        OndemandHistoryLine::query()->active($companyId)->toBase()->where('category', 'like', '%出荷%')
            ->whereNotNull('item_name')->whereNotNull('remarks')
            ->selectRaw('item_name, remarks, COUNT(*) as n')->groupBy('item_name', 'remarks')->orderByDesc('n')->get()
            ->each(function ($row) use (&$destinations) {
                if (count($destinations[$row->item_name] ?? []) < 30) {
                    $destinations[$row->item_name][] = (string) $row->remarks;
                }
            });

        return [
            'company' => self::COMPANY,
            'sections' => array_values(array_filter(array_map(
                fn ($label, $items) => ['label' => (string) $label, 'items' => $items],
                array_keys($sections), $sections
            ), fn ($s) => $s['items'] !== [])),
            'categoryOf' => (object) $categoryOf,
            'works' => $works->map(fn ($w) => [
                (string) $w->item_name, (string) $w->format_size,
                $w->color_count === null ? '' : (string) (float) $w->color_count, (int) $w->n,
            ])->values(),
            'parts' => (object) $parts,
            'destinations' => (object) $destinations,
            'clients' => array_column($this->catalog->clients($companyId), 'name'),
        ];
    }

    /** 得意先の過去の受注で、各項目が使われた割合(会話の選択肢の並びに使う) */
    public function suggest(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $names = $this->clientNames($companyId, (string) $request->query('client', ''));
        $lines = fn () => OndemandHistoryLine::query()->active($companyId)->toBase()
            ->when($names !== [], fn ($q) => $q->whereIn('client_name', $names));
        $order = 'CONCAT(source_year, \'|\', '.self::ORDER_KEY.')';
        $total = (int) $lines()->selectRaw("COUNT(DISTINCT {$order}) as n")->value('n');

        $items = $total === 0 ? [] : $lines()->whereNotNull('item_name')
            ->selectRaw("item_name, COUNT(DISTINCT {$order}) as n")->groupBy('item_name')->get()
            ->mapWithKeys(fn ($r) => [$r->item_name => round($r->n / $total, 4)])->all();

        return response()->json([
            'basis' => $names !== [] ? "この得意先の過去{$total}件の受注から多い順に出しています。" : "全部の受注{$total}件から多い順に出しています。",
            'items' => (object) $items,
        ]);
    }

    public function prices(Request $request)
    {
        [$companyId, $input, $names] = $this->priceInput($request, ['rows' => ['required', 'array', 'max:200'], 'rows.*' => ['array']]);

        return response()->json($this->book->lookup($companyId, array_map($this->row(...), array_values($input['rows'])), $names, [], $input['as_of'] ?? null));
    }

    public function basis(Request $request)
    {
        [$companyId, $input, $names] = $this->priceInput($request, ['row' => ['required', 'array']]);

        return response()->json($this->book->lookup($companyId, [$this->row($input['row'])], $names, [], $input['as_of'] ?? null)[0]);
    }

    private function priceInput(Request $request, array $rules): array
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $input = $request->validate($rules + ['as_of' => ['nullable', 'date_format:Y-m-d'], 'client' => ['nullable', 'string', 'max:255']]);

        return [$companyId, $input, $this->clientNames($companyId, (string) ($input['client'] ?? ''))];
    }

    // 画面から来る行の値は、文字か数だけにする
    private function row(array $row): array
    {
        return array_map(fn ($v) => is_scalar($v) ? mb_substr((string) $v, 0, 500) : '',
            array_intersect_key($row, array_flip(['category', 'item_name', 'part_name', 'format_size', 'color_count'])));
    }

    /** 得意先名の表記ゆれ(全角・半角など)をまとめる。過去にない名前は空 */
    private function clientNames(int $companyId, string $name): array
    {
        return trim($name) === '' ? [] : ($this->catalog->client($companyId, $this->catalog->clientHash($name))['names'] ?? []);
    }

    // ---- 似た過去の仕事 ----

    public function similar(Request $request)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $text = fn (string $key): string => trim(mb_substr((string) $request->query($key, ''), 0, 100));
        $names = $this->clientNames($companyId, $text('client'));
        $words = preg_split('/[\s　]+/u', $text('q'), -1, PREG_SPLIT_NO_EMPTY);

        $query = OndemandHistoryLine::query()->active($companyId)->toBase()
            ->selectRaw('MIN(id) as ref, MAX(client_name) as client, MAX(product_name) as product, MAX(plate_date) as date, '
                .'SUM(line_amount) as total, COUNT(*) as line_count')
            ->groupByRaw('source_year, '.self::ORDER_KEY)
            ->havingRaw('SUM(line_amount) > 0')
            ->orderByDesc('date')->orderByDesc('ref')->limit(50);
        if ($text('client') !== '') {
            $query->whereIn('client_name', $names);
        }
        foreach ($words as $word) {
            $query->where('product_name', 'like', '%'.addcslashes($word, '%_\\').'%');
        }
        if ($text('size') !== '') {
            $query->havingRaw('SUM(format_size = ?) > 0', [$text('size')]);
        }

        return response()->json($query->get()->map(fn ($o) => [
            'id' => (int) $o->ref, 'date' => substr((string) $o->date, 0, 10), 'client' => (string) $o->client,
            'title' => (string) $o->product, 'total' => (float) $o->total, 'rows' => (int) $o->line_count,
        ]));
    }

    public function past(Request $request, int $id)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $first = OndemandHistoryLine::query()->active($companyId)->findOrFail($id);
        $lines = $this->catalog->lines($companyId, [
            'source_year' => $first->source_year,
            'order_key' => $first->order_number ?? 'row'.$first->source_row_number,
        ]);

        return response()->json([
            'date' => $first->plate_date?->format('Y-m-d') ?? '',
            'client' => (string) $first->client_name,
            'title' => (string) $first->product_name,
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
        return response()->json($this->saved($request)->orderByDesc('updated_at')->limit(1000)->get()
            ->map(function (OndemandSheet $row) {
                $meta = json_decode($row->meta, true) ?: [];
                $text = fn (string $key): string => is_scalar($meta[$key] ?? null) ? (string) $meta[$key] : '';

                return ['id' => $row->code, 'saved_at' => $row->updated_at->format('Y-m-d H:i'), 'client' => $text('client'),
                    'title' => $text('title'), 'copies' => $text('copies'), 'total' => $text('total')];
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
        $body = json_decode($request->getContent(), true);
        $this->saved($request)->where('code', (string) ($body['id'] ?? ''))->delete();

        return response()->json((object) []);
    }

    private function saved(Request $request)
    {
        return OndemandSheet::where('company_id', $this->ondemandCompanyId($request->user()));
    }
}
