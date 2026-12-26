<?php

namespace Tests\Feature\Ondemand;

use App\Models\Ondemand\OndemandEstimate;
use App\Models\Ondemand\OndemandEstimateLine;
use App\Services\Ondemand\EstimateForm;
use Tests\TestCase;

/** 値はすべて架空。DB は使わない */
class EstimateFormTest extends TestCase
{
    public function test_様式に明細と合計の式が入る(): void
    {
        $sheet = (new EstimateForm)->spreadsheet($this->estimate(2))->getSheet(0);

        $this->assertSame('架空商事　御中', $sheet->getCell('A11')->getValue());
        $this->assertSame('架空の項目0', $sheet->getCell('A20')->getValue());
        // 1行目も小計に含める
        $this->assertSame('=SUM(G20:G44)-H47', $sheet->getCell('H45')->getValue());
        // 100×2行 - 値引き50 = 150、非課税 100
        $this->assertEquals(50, $sheet->getCell('H45')->getCalculatedValue());
        $this->assertEquals(5, $sheet->getCell('H46')->getCalculatedValue());
        $this->assertEquals(100, $sheet->getCell('H47')->getValue());
        $this->assertEquals(155, $sheet->getCell('H48')->getCalculatedValue());
    }

    public function test_25行を超えても合計が合う(): void
    {
        $sheet = (new EstimateForm)->spreadsheet($this->estimate(30))->getSheet(0);

        // 30行 + 値引き1行 = 31行なので、6行増える
        $this->assertSame('合計', $sheet->getCell('G54')->getValue());
        $this->assertEquals(30 * 100 - 50 - 100, $sheet->getCell('H51')->getCalculatedValue());
        $this->assertEquals(2950 + 285, $sheet->getCell('H54')->getCalculatedValue());
    }

    /** 1行100円。最後の行は非課税。値引き50円 */
    private function estimate(int $count): OndemandEstimate
    {
        $estimate = new OndemandEstimate([
            'estimate_date' => '2026-12-26', 'client_name' => '架空商事', 'product_name' => '架空冊子', 'adjustment' => -50,
        ]);
        $estimate->setRelation('lines', collect(range(0, $count - 1))->map(fn ($i) => (new OndemandEstimateLine)->forceFill([
            'label' => "架空の項目{$i}", 'quantity' => 10, 'unit_price' => 10, 'amount' => 100, 'tax_free' => $i === $count - 1,
        ])));

        return $estimate;
    }
}
