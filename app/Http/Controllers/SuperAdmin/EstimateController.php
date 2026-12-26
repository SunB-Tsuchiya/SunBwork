<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\Estimates\KeyRules;
use App\Services\Estimates\PriceHistory;
use App\Services\Estimates\PriceLookup;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Normalizer;

// 見積(サンエー印刷)の画面と問い合わせ先。画面は見積アプリ(mitsumori_sa/web)のファイルを写したもの(resources/estimates)。
// 実績は見積用DB(接続 estimates)を読むだけ。保存・似た仕事・用紙の値上げは、まだ移植していない。
class EstimateController extends Controller
{
    private const COMPANY = 1;

    private const NOT_YET = ['similarBtn', 'saveBtn', 'listBtn', 'hikeBtn']; // 画面で隠すボタン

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
        $lookup = new PriceLookup(new PriceHistory);
        $asOf = ($input['as_of'] ?? null) ?: now()->addDay()->toDateString();

        return response()->json(array_map(
            fn (array $row) => $lookup->unitPrice($this->row($row), $input['size'] ?? '', $asOf),
            array_values($request->input('rows'))
        ));
    }

    public function basis(Request $request)
    {
        $input = $request->validate(['as_of' => 'nullable|date_format:Y-m-d', 'size' => 'nullable|string|max:100', 'row' => 'required|array']);
        $out = (new PriceLookup(new PriceHistory))->basis($this->row($request->input('row')), $input['size'] ?? '',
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
