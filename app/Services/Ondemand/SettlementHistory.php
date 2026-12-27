<?php

namespace App\Services\Ondemand;

use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandImport;
use App\Models\Ondemand\OndemandSettlement;

/**
 * 確定した精算を通算データ(過去の明細)に足す。
 * 同じ受注番号が Excel の取り込みにあれば、Excel を正として足さない。
 */
class SettlementHistory
{
    public const ADDED = 'added';

    public const EXCEL = 'excel';

    public const REMOVED = 'removed';

    public const SKIPPED = 'skipped';

    /** この精算の行を作り直す。結果は上の定数 */
    public function sync(OndemandSettlement $settlement): string
    {
        $importId = OndemandImport::where('company_id', $settlement->company_id)->where('is_active', true)->value('id');
        if (! $importId) {
            return self::SKIPPED;
        }
        OndemandHistoryLine::where('import_id', $importId)->where('settlement_id', $settlement->id)->delete();
        if (! $settlement->confirmed) {
            return self::REMOVED;
        }
        $order = trim((string) $settlement->order_number);
        $date = substr((string) $settlement->plate_date, 0, 10);
        if ($order === '' || $date === '') {
            return self::SKIPPED;
        }
        if (OndemandHistoryLine::where('import_id', $importId)->whereNull('settlement_id')->where('order_number', $order)->exists()) {
            return self::EXCEL;
        }
        $records = $this->records($settlement, $importId, $order, $date);
        if ($records) {
            OndemandHistoryLine::insert($records);
        }

        return $records ? self::ADDED : self::SKIPPED;
    }

    /** 取り込みを入れ替えたあとに、確定した精算を足し直す */
    public function syncAll(int $companyId): void
    {
        $importId = OndemandImport::where('company_id', $companyId)->where('is_active', true)->value('id');
        OndemandHistoryLine::where('import_id', $importId)->whereNotNull('settlement_id')->delete();
        foreach (OndemandSettlement::where('company_id', $companyId)->where('confirmed', true)->orderBy('id')->get() as $settlement) {
            $this->sync($settlement);
        }
    }

    private function records(OndemandSettlement $settlement, int $importId, string $order, string $date): array
    {
        $data = json_decode($settlement->data, true) ?: [];
        $number = fn ($v): float => (float) str_replace([',', '，', ' '], '', is_scalar($v) ? (string) $v : '');
        $has = fn ($v): bool => is_scalar($v) && (string) $v !== '';
        $text = fn ($v, int $max): ?string => is_scalar($v) && (string) $v !== '' ? mb_substr((string) $v, 0, $max) : null;

        $records = [];
        foreach (array_values($data['rows'] ?? []) as $i => $row) {
            if (! is_array($row) || ! empty($row['removed'])) {
                continue;
            }
            // 金額の出し方は、精算の画面と同じ
            $amount = $has($row['over'] ?? null) ? $number($row['over'])
                : ($has($row['price'] ?? null) && $has($row['qty'] ?? null) ? round($number($row['qty']) * $number($row['price'])) : 0.0);
            $item = $text($row['name'] ?? null, 191);
            if ($item === null && $amount == 0.0) {
                continue;
            }
            $records[] = [
                'import_id' => $importId,
                'company_id' => $settlement->company_id,
                'settlement_id' => $settlement->id,
                'source_year' => (int) substr($date, 0, 4),
                'source_row_number' => $i + 1,
                'order_number' => mb_substr($order, 0, 64),
                'client_name' => $text($data['client'] ?? null, 255),
                'product_name' => $text($data['title'] ?? null, 500),
                'part_name' => $text($row['part'] ?? null, 500),
                'category' => $text($row['category'] ?? null, 100),
                'item_name' => $item,
                'remarks' => $text($row['note'] ?? null, 2000),
                'format_size' => $text($row['size'] ?? null, 100),
                'quantity' => $has($row['qty'] ?? null) ? $number($row['qty']) : null,
                'unit_price' => $has($row['price'] ?? null) ? $number($row['price']) : null,
                'line_amount' => $amount,
                'order_amount' => $amount,
                'plate_date' => $date,
            ];
        }

        return $records;
    }
}
