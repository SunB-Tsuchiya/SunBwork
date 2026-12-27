<?php

namespace App\Http\Controllers\SunA\Sales;

use App\Http\Controllers\Controller;
use App\Services\SunA\Sales\Estimates\EstimateModels;
use App\Services\SunA\Sales\Estimates\KeyRules;
use App\Services\SunA\Sales\Estimates\PriceHistory;
use App\Services\SunA\Sales\Estimates\PriceHike;
use App\Services\SunA\Sales\Estimates\PriceLookup;
use App\Services\SunA\Sales\Estimates\SimilarJobs;
use InvalidArgumentException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Normalizer;

// 見積(サンエー印刷)の画面と問い合わせ先。画面は見積アプリ(mitsumori_sa/web)のファイルを写したもの(resources/estimates)。
// 実績は見積用DB(接続 estimates)を読むだけ。保存した見積と用紙の値上げは、SunBwork本体のDBに置く。
// どのモデル(誰の実績)を使うかは、画面が X-Estimate-Model で送る。使えるかどうかは毎回確かめる。
class EstimateController extends Controller
{
    private const NOT_YET = []; // まだ使えず、画面で隠すボタン

    // ---- 一覧の画面 ----

    public function index(Request $request)
    {
        return Inertia::render('SunA/Sales/Estimates/Index', [
            'rows' => $this->savedList($request)->getData(true),
            'ready' => EstimateModels::availableTo($request->user()) !== [],
        ]);
    }

    /** 過去の案件(実績DBから、見るだけ) */
    public function history(Request $request)
    {
        $models = EstimateModels::availableTo($request->user());
        $word = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $rows = $models === [] ? null : DB::connection('estimates')->table('suna_est_estimates')
            ->whereIn('model_id', array_column($models, 'id'))->where('source', 'import')
            ->when($word !== '', fn ($q) => $q->where('title', 'like', '%'.addcslashes($word, '%_\\').'%'))
            ->orderByDesc('estimated_on')->orderByDesc('id')
            ->select(['id', 'estimated_on', 'title', 'size_label', 'copies', 'color_spec', 'finishing_summary'])
            ->paginate(50)->withQueryString();

        return Inertia::render('SunA/Sales/Estimates/History', ['rows' => $rows, 'q' => $word]);
    }

    public function sheet(Request $request)
    {
        if (EstimateModels::availableTo($request->user()) === []) {
            return response('<!doctype html><meta charset="utf-8"><title>見積もり作成</title>'
                .'<p style="font-family:sans-serif;padding:2rem">単価の実績データが、まだ登録されていません。登録されると、ここで見積もりを作れます。</p>');
        }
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

    // ---- モデル(参照する実績) ----

    public function models(Request $request)
    {
        $user = $request->user();
        $models = EstimateModels::availableTo($user);

        return response()->json(['models' => $models,
            'default' => EstimateModels::defaultId($models, $user?->id, $user?->department_id, $user?->company_id)]);
    }

    private function modelId(Request $request): int
    {
        $user = $request->user();
        $models = EstimateModels::availableTo($user);
        $asked = $request->header('X-Estimate-Model');
        $id = $asked === null
            ? EstimateModels::defaultId($models, $user?->id, $user?->department_id, $user?->company_id)
            : (int) $asked;
        abort_unless(in_array($id, array_column($models, 'id'), true), 403, 'このモデルは使えません');

        return $id;
    }

    public function options(Request $request)
    {
        return $this->data($request, 'options');
    }

    public function suggest(Request $request)
    {
        $size = mb_substr((string) $request->query('size', ''), 0, 40);
        $key = preg_match('/[AB]\d/u', mb_strtoupper(Normalizer::normalize($size, Normalizer::FORM_KC)), $m)
            ? 't:'.$m[0] : 'c:'.KeyRules::bucket($size);

        return $this->data($request, 'suggest:'.$key);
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
        $lookup = new PriceLookup(new PriceHistory(null, $this->modelId($request)), $this->hikeList());
        $asOf = ($input['as_of'] ?? null) ?: now()->addDay()->toDateString();

        return response()->json(array_map(
            fn (array $row) => $lookup->unitPrice($this->row($row), $input['size'] ?? '', $asOf),
            array_values($request->input('rows'))
        ));
    }

    public function basis(Request $request)
    {
        $input = $request->validate(['as_of' => 'nullable|date_format:Y-m-d', 'size' => 'nullable|string|max:100', 'row' => 'required|array']);
        $out = (new PriceLookup(new PriceHistory(null, $this->modelId($request)), $this->hikeList()))->basis($this->row($request->input('row')), $input['size'] ?? '',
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

    public function savedList(Request $request)
    {
        return response()->json($this->saved($request)->orderByDesc('updated_at')->get(['id', 'meta', 'updated_at'])
            ->map(function ($row) {
                $meta = json_decode($row->meta, true) ?: [];
                $text = fn (string $key): string => is_scalar($meta[$key] ?? null) ? (string) $meta[$key] : '';

                return ['id' => $row->id, 'saved_at' => substr((string) $row->updated_at, 0, 16), 'client' => $text('client'),
                    'title' => $text('title'), 'copies' => $text('copies'), 'total' => $text('total')];
            })->all());
    }

    public function savedShow(Request $request, string $id)
    {
        $row = $this->saved($request)->where('id', $id)->first();
        if (! $row) {
            return response()->json(['error' => '保存した見積が見つかりません'], 404);
        }
        $json = '{"saved_at":'.json_encode(substr((string) $row->updated_at, 0, 16)).',"ref_model":'.(int) $row->model_id.',"meta":'.$row->meta.',"model":'.$row->model.'}';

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
        $values = ['user_id' => $request->user()?->id, 'model_id' => $this->modelId($request), 'meta' => json_encode($body->meta, $flags),
            'model' => json_encode($body->model, $flags), 'updated_at' => now()];
        if (DB::table('suna_estimate_saved')->where('id', $id)->exists()) {
            abort_unless($this->saved($request)->where('id', $id)->exists(), 403, 'このモデルは使えません');
            DB::table('suna_estimate_saved')->where('id', $id)->update($values);
        } else {
            DB::table('suna_estimate_saved')->insert($values + ['id' => $id, 'created_at' => now()]);
        }

        return response()->json(['id' => $id]);
    }

    public function delete(Request $request)
    {
        $this->saved($request)->where('id', (string) ($this->body($request)['id'] ?? ''))->delete();

        return response()->json((object) []);
    }

    // 保存した見積のうち、使えるモデルで作ったもの
    private function saved(Request $request)
    {
        return DB::table('suna_estimate_saved')->whereIn('model_id', array_column(EstimateModels::availableTo($request->user()), 'id'));
    }

    // ---- 似た過去の仕事 ----

    public function similar(Request $request)
    {
        $text = fn (string $key): string => mb_substr((string) $request->query($key, ''), 0, 100);
        $copies = preg_match('/^\d+$/D', $text('copies')) ? (int) $text('copies') : 0;

        return response()->json(SimilarJobs::load($this->modelId($request))->search($text('size'), $copies, $text('color'), $text('q')));
    }

    public function past(Request $request, int $id)
    {
        $detail = SimilarJobs::load($this->modelId($request), $id)->detail($id);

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

    private function data(Request $request, string $name)
    {
        $json = DB::connection('estimates')->table('suna_est_app_data')
            ->where('model_id', $this->modelId($request))->where('name', $name)->value('data_json');
        abort_if($json === null, 404, '画面のデータがありません。取り込みを実行してください。');

        return response($json)->header('Content-Type', 'application/json; charset=utf-8');
    }
}
