<?php

namespace App\Http\Controllers\Ondemand;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Ondemand\Concerns\AuthorizesOndemand;
use App\Models\Ondemand\OndemandSettlement;
use App\Models\Ondemand\OndemandSheet;
use Illuminate\Http\Request;

/** 精算。保存した見積の写しを直して持つ(元の見積は変えない) */
class SettlementController extends Controller
{
    use AuthorizesOndemand;

    public function page(Request $request, SheetController $sheets)
    {
        $companyId = $this->ondemandCompanyId($request->user());
        $flags = JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR;
        $head = '<meta name="csrf-token" content="'.e(csrf_token()).'">'
            .'<script>window.OD = '.json_encode($sheets->options($companyId), $flags).';</script>';
        $html = str_replace('</head>', $head.'</head>', file_get_contents(resource_path('ondemand/settlement.html')));

        return response($html)->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'no-store');
    }

    public function show(Request $request)
    {
        $sheet = $this->sheet($request, (string) $request->query('id'));
        $settlement = OndemandSettlement::where('sheet_id', $sheet->id)->first();

        // 保存した内容は、形を変えずに返す
        return response('{"settlement":'.($settlement->data ?? 'null').',"model":'.$sheet->model.'}')
            ->header('Content-Type', 'application/json; charset=utf-8')->header('Cache-Control', 'no-store');
    }

    public function save(Request $request)
    {
        $raw = $request->getContent();
        $body = strlen($raw) <= 500_000 ? json_decode($raw) : null;
        if (! is_object($body) || ! is_object($body->data ?? null) || ! is_array($body->data->rows ?? null)) {
            return response()->json(['error' => '入力を確認してください(大きすぎるか、形が違います)'], 400);
        }
        $sheet = $this->sheet($request, is_string($body->id ?? null) ? $body->id : '');
        $text = fn (string $key, int $max): ?string => is_string($body->data->$key ?? null) && $body->data->$key !== ''
            ? mb_substr($body->data->$key, 0, $max) : null;
        $date = $text('plate_date', 10);

        OndemandSettlement::updateOrCreate(['sheet_id' => $sheet->id], [
            'company_id' => $sheet->company_id,
            'user_id' => $request->user()->id,
            'order_number' => $text('order_number', 64),
            'plate_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $date) ? $date : null,
            'confirmed' => ($body->data->done ?? false) === true,
            'data' => json_encode($body->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);

        return response()->json((object) []);
    }

    private function sheet(Request $request, string $code): OndemandSheet
    {
        return OndemandSheet::where('company_id', $this->ondemandCompanyId($request->user()))->where('code', $code)->firstOrFail();
    }
}
