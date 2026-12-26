<?php

namespace Tests\Feature\Ondemand;

use App\Models\Ondemand\OndemandEstimate;
use App\Models\Ondemand\OndemandEstimateLine;
use App\Services\Ondemand\EstimateForm;
use Tests\TestCase;

/** 値はすべて架空。DB は使わない */
class EstimateFormTest extends TestCase
{
    public function test_区分ごとに小計し_合計の式が合う(): void
    {
        $estimate = new OndemandEstimate([
            'estimate_date' => '2026-12-26', 'client_name' => '架空商事', 'product_name' => '架空冊子', 'adjustment' => -50,
        ]);
        $line = fn (?string $category, int $amount, bool $free = false) => (new OndemandEstimateLine)->forceFill([
            'category' => $category, 'item_name' => '架空項目', 'quantity' => 1, 'unit_price' => $amount,
            'amount' => $amount, 'tax_free' => $free, 'format_size' => 'A4', 'color_count' => 4,
        ]);
        $estimate->setRelation('lines', collect([$line('区分1', 100), $line('区分1', 200), $line(null, 1000, true)]));

        $sheet = (new EstimateForm)->spreadsheet($estimate)->getSheet(0);

        $this->assertSame('架空商事　御中', $sheet->getCell('A4')->getValue());
        $this->assertSame('区分1', $sheet->getCell('A15')->getValue());
        $this->assertSame('A4　4色', $sheet->getCell('C15')->getValue());
        $this->assertEquals(300, $sheet->getCell('F17')->getCalculatedValue());
        $this->assertSame('その他', $sheet->getCell('A18')->getValue());
        $this->assertEquals(1000, $sheet->getCell('F19')->getCalculatedValue());
        // 小計 1300、調整 -50、非課税 1000 → 税は (1300-50-1000) の 10% = 25
        $this->assertEquals(1300, $sheet->getCell('F21')->getCalculatedValue());
        $this->assertEquals(25, $sheet->getCell('F24')->getCalculatedValue());
        $this->assertEquals(1275, $sheet->getCell('F25')->getCalculatedValue());
        $this->assertEquals(1275, $sheet->getCell('F11')->getCalculatedValue());
    }
}
