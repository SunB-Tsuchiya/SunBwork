<?php

namespace Tests\Unit\Ondemand;

use App\Services\Ondemand\SeriesAnalysis;
use App\Services\Ondemand\SeriesKey;
use PHPUnit\Framework\TestCase;

/** 値はすべて架空 */
class SeriesAnalysisTest extends TestCase
{
    public function test_年と季節を除いて同じ案件にまとめる(): void
    {
        $this->assertSame(
            SeriesKey::product('2025年度 架空テスト 春季', 'year'),
            SeriesKey::product('2026年度　架空テスト（春季）', 'year')
        );
        $this->assertNotSame(SeriesKey::product('架空テスト春季', 'year'), SeriesKey::product('架空テスト夏季', 'year'));
        $this->assertSame(SeriesKey::product('架空テスト春季 第1回', 'series'), SeriesKey::product('架空テスト夏季 第2回', 'series'));
    }

    public function test_季節と回数は時期として分け_学年の数字は残す(): void
    {
        $this->assertSame(
            SeriesKey::product('2025年度 架空テスト 春季 第1回', 'case'),
            SeriesKey::product('2026年度 架空テスト 夏季 第2回', 'case')
        );
        $this->assertNotSame(SeriesKey::product('架空テスト 小3', 'case'), SeriesKey::product('架空テスト 小4', 'case'));
        $this->assertSame('春季 第1回', SeriesKey::slot('架空テスト 春季 第1回'));
    }

    public function test_過去だけで予想し_結果に名前と金額を含めない(): void
    {
        $analysis = new SeriesAnalysis;
        $orders = $analysis->orders([
            $this->line(2025, 'D-1', '架空テスト春季', 987654, '2025-03-01'),
            $this->line(2026, 'D-2', '架空テスト春季', 987654, '2026-03-01'),
        ]);
        $result = $analysis->analyze($orders);

        $this->assertStringContainsString('±10%以内 100.0%', $result['次の金額の予想（年を除くと同じ）']['前回と同じ']);
        $this->assertSame('50.0%（1件）', $result['次の金額の予想（年を除くと同じ）']['予想できた受注（前の実績がある）']);

        $this->assertStringContainsString('±1%以内 100.0%', $result['台数が分かる場合: 同じ案件の直近の単価×台数']['その受注の予想']);

        $output = json_encode($result, JSON_UNESCAPED_UNICODE);
        foreach (['架空', '987654', 'D-1'] as $value) {
            $this->assertStringNotContainsString($value, $output);
        }
    }

    private function line(int $year, string $order, string $product, int $amount, string $date): array
    {
        return [
            'source_year' => $year, 'source_row_number' => 3, 'order_number' => $order,
            'client_name' => '架空商事', 'product_name' => $product, 'part_name' => null,
            'category' => '架空分類', 'item_name' => '架空項目', 'format_size' => 'A4', 'color_count' => 4,
            'quantity' => 1, 'unit_price' => $amount, 'line_amount' => $amount, 'plate_date' => $date,
        ];
    }
}
