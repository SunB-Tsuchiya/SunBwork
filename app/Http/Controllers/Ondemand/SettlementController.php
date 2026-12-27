<?php

namespace App\Http\Controllers\Ondemand;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Ondemand\Concerns\AuthorizesOndemand;
use App\Models\Ondemand\OndemandSettlement;
use App\Models\Ondemand\OndemandSheet;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** 精算。保存した見積の写しを直して持つ(元の見積は変えない) */
class SettlementController extends Controller
{
    use AuthorizesOndemand;

    /** 保存した見積と、精算の進み具合の一覧 */
    public function index(Request $request)
    {
        return Inertia::render('Ondemand/Settlements/Index', ['rows' => $this->rows($request)]);
    }

    /** 見積もり一覧。精算が確定したものは出さない */
    public function estimates(Request $request)
    {
        return Inertia::render('Ondemand/Estimates/Index', [
            'rows' => $this->rows($request)->where('status', '!=', '確定')->values(),
        ]);
    }

    private function rows(Request $request)
    {
        $companyId = $this->ondemandViewCompanyId($request->user());
        $settlements = OndemandSettlement::where('company_id', $companyId)->get(['sheet_id', 'confirmed', 'order_number'])->keyBy('sheet_id');

        $rows = OndemandSheet::where('company_id', $companyId)->orderByDesc('updated_at')->limit(1000)->get()
            ->map(function (OndemandSheet $sheet) use ($settlements) {
                $meta = json_decode($sheet->meta, true) ?: [];
                $model = json_decode($sheet->model, true) ?: [];
                $text = fn (string $key): string => is_scalar($meta[$key] ?? null) ? (string) $meta[$key] : '';
                $settlement = $settlements->get($sheet->id);

                return [
                    'id' => $sheet->code,
                    'saved_at' => $sheet->updated_at->format('Y-m-d H:i'),
                    'estimate_date' => (string) ($model['plans'][$model['active'] ?? 0]['date'] ?? ''),
                    'client' => $text('client'),
                    'title' => $text('title'),
                    // 案が複数あるときは「A / B」の形。並べ替えには最初の案の金額を使う
                    'total_label' => $text('total'),
                    'total' => (float) str_replace(',', '', explode('/', $text('total'))[0]),
                    'status' => $settlement ? ($settlement->confirmed ? '確定' : '下書き') : '',
                    'order_number' => (string) ($settlement->order_number ?? ''),
                ];
            });

        return $rows;
    }

    public function show(Request $request, string $code, SheetController $sheets)
    {
        $sheet = $this->sheet($request, $code);
        $settlement = OndemandSettlement::where('sheet_id', $sheet->id)->first();

        return Inertia::render('Ondemand/Settlements/Show', [
            'code' => $sheet->code,
            'model' => json_decode($sheet->model, true),
            'settlement' => $settlement ? json_decode($settlement->data, true) : null,
            'options' => $sheets->options($sheet->company_id),
        ]);
    }

    public function save(Request $request)
    {
        $this->ondemandCompanyId($request->user());
        $raw = $request->getContent();
        $body = strlen($raw) <= 500_000 ? json_decode($raw) : null;
        if (! is_object($body) || ! is_object($body->data ?? null) || ! is_array($body->data->rows ?? null)) {
            return response()->json(['error' => '入力を確認してください(大きすぎるか、形が違います)'], 400);
        }
        $sheet = $this->sheet($request, is_string($body->id ?? null) ? $body->id : '');
        $text = fn (string $key, int $max): ?string => is_string($body->data->$key ?? null) && $body->data->$key !== ''
            ? mb_substr($body->data->$key, 0, $max) : null;
        $date = $text('plate_date', 10);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $date) ? $date : null;
        $order = trim((string) $text('order_number', 64));
        $done = ($body->data->done ?? false) === true;
        // 確定した精算は通算データに足すので、重複を防ぐ受注番号と日付が要る
        if ($done) {
            if ($order === '' || $date === null) {
                return response()->json(['error' => '確定するには、受注番号とSB下版日を入れてください。'], 422);
            }
            if (OndemandSettlement::where('company_id', $sheet->company_id)->where('confirmed', true)
                ->where('order_number', $order)->where('sheet_id', '!=', $sheet->id)->exists()) {
                return response()->json(['error' => 'この受注番号の精算は、すでに確定しています。'], 422);
            }
        }

        $settlement = OndemandSettlement::updateOrCreate(['sheet_id' => $sheet->id], [
            'company_id' => $sheet->company_id,
            'user_id' => $request->user()->id,
            'order_number' => $order !== '' ? $order : null,
            'plate_date' => $date,
            'confirmed' => $done,
            'data' => json_encode($body->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        ]);

        return response()->json(['history' => app(\App\Services\Ondemand\SettlementHistory::class)->sync($settlement)]);
    }

    private function sheet(Request $request, string $code): OndemandSheet
    {
        return OndemandSheet::where('company_id', $this->ondemandViewCompanyId($request->user()))->where('code', $code)->firstOrFail();
    }
}
