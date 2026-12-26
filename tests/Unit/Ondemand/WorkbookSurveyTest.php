<?php

namespace Tests\Unit\Ondemand;

use App\Services\Ondemand\WorkbookSurvey;
use PHPUnit\Framework\TestCase;

/** 値はすべて架空 */
class WorkbookSurveyTest extends TestCase
{
    public function test_件数と一致率を数える(): void
    {
        $result = (new WorkbookSurvey)->survey([
            $this->row('T1', quantity: 10, price: 5, amount: 50, order: 80),
            $this->row('T1', quantity: 3, price: 10, amount: 30, order: null),
            $this->row('T2', quantity: 2, price: 100, amount: 999, order: 999),
            $this->row(null, quantity: null, price: null, amount: 0, order: 0),
        ]);

        $this->assertSame('4', $result['件数']['明細の行数']);
        $this->assertSame('3', $result['件数']['受注の数']);
        $this->assertSame('50.0%（2件）', $result['台数×単価=金額']['一致']);
        $this->assertSame('25.0%（1件）', $result['台数×単価=金額']['不一致']);
        $this->assertSame('100.0%（1件）', $result['受注金額の入り方']['複数行の受注: 1行だけに入る']);
        $this->assertSame('100.0%（3件）', $result['受注金額の入り方']['金額の合計 = 受注金額の合計（受注ごと）']);
    }

    public function test_0以下と不一致の内訳を数える(): void
    {
        $result = (new WorkbookSurvey)->survey([
            $this->row('T1', quantity: 10, price: 5, amount: 0, order: 0),
            $this->row('T1', quantity: 1, price: -100, amount: -100, order: 0),
            $this->row('T1', quantity: 3, price: 33, amount: 105, order: 0),
            $this->row('T1', quantity: 0, price: 0, amount: 500, order: 500),
        ]);

        $this->assertSame('50.0%（1件）', $result['金額が0以下の行の内訳']['0円の行']);
        $this->assertSame('100.0%（1件）', $result['金額が0以下の行の内訳']['マイナスのうち: 単価がマイナス']);
        $this->assertSame('33.3%（1件）', $result['不一致の行の内訳（重複あり）']['差が10円以内（丸め）']);
        $this->assertSame('33.3%（1件）', $result['不一致の行の内訳（重複あり）']['単価が0で金額がある（一式など）']);
        $this->assertSame('全4行のうち不一致 75.0%（3件）', $result['不一致の分類への偏り']['不一致が1番目に多い分類']);
    }

    public function test_結果に実データの値を含めない(): void
    {
        $result = (new WorkbookSurvey)->survey([
            $this->row('ORDER-SECRET', quantity: 1, price: 123456, amount: 123456, order: 123456),
        ]);

        $output = json_encode($result, JSON_UNESCAPED_UNICODE);
        foreach (['SECRET', '123456', '架空'] as $value) {
            $this->assertStringNotContainsString($value, $output);
        }
    }

    private function row(?string $number, ?float $quantity, ?float $price, ?float $amount, ?float $order): array
    {
        return [
            'order_number' => $number,
            'client_name' => '架空の得意先',
            'product_name' => '架空の品名',
            'part_name' => '架空の部品',
            'category' => '架空の分類',
            'item_name' => '架空の項目',
            'progress' => null,
            'remarks' => null,
            'format_size' => '架空判',
            'color_count' => 4.0,
            'quantity' => $quantity,
            'unit_price' => $price,
            'line_amount' => $amount,
            'order_amount_component' => $order,
            'plate_date' => '2026-01-15',
        ];
    }
}
