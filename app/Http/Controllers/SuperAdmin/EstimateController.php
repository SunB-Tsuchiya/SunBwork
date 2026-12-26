<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\Estimates\KeyRules;
use App\Services\Estimates\PriceHistory;
use App\Services\Estimates\PriceHike;
use App\Services\Estimates\PriceLookup;
use App\Services\Estimates\SimilarJobs;
use InvalidArgumentException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Normalizer;

// 見積(サンエー印刷)の画面と問い合わせ先。画面は見積アプリ(mitsumori_sa/web)のファイルを写したもの(resources/estimates)。
// 実績は見積用DB(接続 estimates)を読むだけ。保存した見積と用紙の値上げは、SunBwork本体のDBに置く。
class EstimateController extends Controller
{
    private const COMPANY = 1;

    private const NOT_YET = []; // まだ使えず、画面で隠すボタン

    public function sheet()
    {
        $head = '<meta name="csrf-token" content="'.e(csrf_token()).'">'
            .'<script>window.ESTIMATE_OFF = '.json_encode(self::NOT_YET).';</script>';
        $html = str_replace('</head>', $head.'</head>', file_get_contents(resource_path('estimates/sheet.html')));

        return response($html)->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'no-store');
    }

    public function script(string $script)
    {
        return response(file_get_contents(resource_path('estimates/'.basename($script))))
            ->header('Content-Type', 'text/javascript; charset=utf-8')->header('Cache-Control', 'no-store');
    }

    public function options()
    {
        return $this->data('options');
    }

    public function suggest(Request $request)
    {
        $size = mb_substr((string) $request->query('size', ''), 0, 40);
        $key = preg_match('/[AB]\d/u', mb_strtoupper(Normalizer::normalize($size, Normalizer::FORM_KC)), $m)
            ? 't:'.$m[0] : 'c:'.KeyRules::bucket($size);

        return $this->data('suggest:'.$key);
    }

    public function aliases()
    {
        $words = json_decode(file_get_contents(resource_path('estimates/aliases.json')), true);

        return response()->json(['words' => $words, 'learned' => (object) []]);
    }

    // 会話で確認した言い換えの記憶は、まだ移植していない
    public function learn()
    {
        return response()->json((object) []);
    }

    public function prices(Request $request)
    {
        $input = $request->validate(['as_of' => 'nullable|date_format:Y-m-d', 'size' => 'nullable|string|max:100',
            'rows' => 'required|array|max:200', 'rows.*' => 'array']);
        $lookup = new PriceLookup(new PriceHistory, $this->hikeList());
        $asOf = ($input['as_of'] ?? null) ?: now()->addDay()->toDateString();

        return response()->json(array_map(
            fn (array $row) => $lookup->unitPrice($this->row($row), $input['size'] ?? '', $asOf),
            array_values($request->input('rows'))
        ));
    }

    public function basis(Request $request)
    {
        $input = $request->validate(['as_of' => 'nullable|date_format:Y-m-d', 'size' => 'nullable|string|max:100', 'row' => 'required|array']);
        $out = (new PriceLookup(new PriceHistory, $this->hikeList()))->basis($this->row($request->input('row')), $input['size'] ?? '',
            ($input['as_of'] ?? null) ?: now()->addDay()->toDateString());
        if ($out['found']) { // どの仕事の実績かを添える
            $jobs = DB::connection('estimates')->table('suna_est_estimates')
                ->whereIn('id', array_column($out['recent'], 'eid'))
                ->get(['id', 'title', 'size_label', 'copies'])->keyBy('id');
            $out['recent'] = array_map(function (array $x) use ($jobs) {
                $job = $jobs->get($x['eid']);
                unset($x['eid']);

                return $x + ['title' => $job->title ?? '', 'size' => $job->size_label ?? '', 'copies' => (int) ($job->copies ?? 0)];
            }, $out['recent']);
        }

        return response()->json($out);
    }

    // ---- 用紙の値上げの登録 ----

    public function hikes()
    {
        return response()->json($this->hikeList());
    }

    public function saveHikes(Request $request)
    {
        try {
            $hikes = PriceHike::clean($this->body($request)['hikes'] ?? null);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 400);
        }
        DB::transaction(function () use ($hikes) {
            DB::table('suna_estimate_paper_hikes')->delete();
            DB::table('suna_estimate_paper_hikes')->insert(array_map(fn (array $h) => $h + ['created_at' => now(), 'updated_at' => now()], $hikes));
        });

        return response()->json($this->hikeList());
    }

    private function hikeList(): array
    {
        return DB::table('suna_estimate_paper_hikes')->orderBy('date')->orderBy('brand')->get()
            ->map(fn ($h) => ['date' => substr((string) $h->date, 0, 10), 'rate' => (float) $h->rate, 'brand' => $h->brand, 'memo' => $h->memo])
            ->all();
    }

    // ---- 見積の保存 ----
    // 画面の内容は、SunBworkの入力の整形(空文字を null にする等)を通さず、送られた本文のまま保存する。

    public function savedList()
    {
        return response()->json(DB::table('suna_estimate_saved')->orderByDesc('updated_at')->get(['id', 'meta', 'updated_at'])
            ->map(function ($row) {
                $meta = json_decode($row->meta, true) ?: [];
                $text = fn (string $key): string => is_scalar($meta[$key] ?? null) ? (string) $meta[$key] : '';

                return ['id' => $row->id, 'saved_at' => substr((string) $row->updated_at, 0, 16), 'client' => $text('client'),
                    'title' => $text('title'), 'copies' => $text('copies'), 'total' => $text('total')];
            })->all());
    }

    public function savedShow(string $id)
    {
        $row = DB::table('suna_estimate_saved')->where('id', $id)->first();
        if (! $row) {
            return response()->json(['error' => '保存した見積が見つかりません'], 404);
        }
        $json = '{"saved_at":'.json_encode(substr((string) $row->updated_at, 0, 16)).',"meta":'.$row->meta.',"model":'.$row->model.'}';

        return response($json)->header('Content-Type', 'application/json; charset=utf-8')->header('Cache-Control', 'no-store');
    }

    public function save(Request $request)
    {
        $raw = $request->getContent();
        $body = strlen($raw) <= 500_000 ? json_decode($raw) : null; // オブジェクトのまま扱う({} が [] にならないように)
        if (! is_object($body) || ! is_object($body->meta ?? null) || ! is_object($body->model ?? null)) {
            return response()->json(['error' => '入力を確認してください(大きすぎるか、形が違います)'], 400);
        }
        $id = is_string($body->id ?? null) && $body->id !== '' ? $body->id : now()->format('Ymd-His').'-'.bin2hex(random_bytes(2));
        if (! preg_match('/^\d{8}-\d{6}-[0-9a-f]{4}$/D', $id)) {
            return response()->json(['error' => '見積の番号が正しくありません'], 400);
        }
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR;
        $values = ['user_id' => $request->user()?->id, 'meta' => json_encode($body->meta, $flags),
            'model' => json_encode($body->model, $flags), 'updated_at' => now()];
        if (DB::table('suna_estimate_saved')->where('id', $id)->exists()) {
            DB::table('suna_estimate_saved')->where('id', $id)->update($values);
        } else {
            DB::table('suna_estimate_saved')->insert($values + ['id' => $id, 'created_at' => now()]);
        }

        return response()->json(['id' => $id]);
    }

    public function delete(Request $request)
    {
        DB::table('suna_estimate_saved')->where('id', (string) ($this->body($request)['id'] ?? ''))->delete();

        return response()->json((object) []);
    }

    // ---- 似た過去の仕事 ----

    public function similar(Request $request)
    {
        $text = fn (string $key): string => mb_substr((string) $request->query($key, ''), 0, 100);
        $copies = preg_match('/^\d+$/D', $text('copies')) ? (int) $text('copies') : 0;

        return response()->json(SimilarJobs::load()->search($text('size'), $copies, $text('color'), $text('q')));
    }

    public function past(int $id)
    {
        $detail = SimilarJobs::load($id)->detail($id);

        return $detail ? response()->json($detail) : response()->json(['error' => '見つかりません'], 404);
    }

    private function body(Request $request): array
    {
        $body = json_decode($request->getContent(), true);

        return is_array($body) ? $body : [];
    }

    // 画面から来る行の値は、文字か数だけにする
    private function row(array $row): array
    {
        return array_map(fn ($v) => is_scalar($v) ? mb_substr((string) $v, 0, 200) : '',
            array_intersect_key($row, array_flip(['sec', 'name', 'ban', 'thick', 'qty'])));
    }

    private function data(string $name)
    {
        $json = DB::connection('estimates')->table('suna_est_app_data')
            ->where('company_id', self::COMPANY)->where('name', $name)->value('data_json');
        abort_if($json === null, 404, '画面のデータがありません。取り込みを実行してください。');

        return response($json)->header('Content-Type', 'application/json; charset=utf-8');
    }
}
