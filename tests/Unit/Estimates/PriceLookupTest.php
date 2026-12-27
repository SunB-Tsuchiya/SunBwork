<?php

namespace Tests\Unit\Estimates;

use App\Services\SunA\Sales\Estimates\KeyRules;
use App\Services\SunA\Sales\Estimates\PriceHistory;
use App\Services\SunA\Sales\Estimates\PriceLookup;
use PHPUnit\Framework\TestCase;

// DBを使わない。値は架空。
class PriceLookupTest extends TestCase
{
    public function test_key_rules(): void
    {
        $this->assertSame('1:A4以下', KeyRules::bucket('Ａ４'));
        $this->assertSame('5:B1以上', KeyRules::bucket('900×1200'));
        $this->assertSame('0:判定できない', KeyRules::bucket(''));
        $this->assertSame(['運賃・配送', '配送(埼玉)', '埼玉'], KeyRules::classify('埼玉県'));
        $this->assertSame(['梱包・包装', 'クラフト包装', ''], KeyRules::classify('500部 クラフト包装'));
        $this->assertSame(['折り', '巻3折', ''], KeyRules::classify('巻３折'));
        $this->assertSame('2:100〜499', KeyRules::band(100));
    }

    public function test_paper_price_reflects_a_later_price_increase(): void
    {
        $data = ['["paper","架空紙","菊","90kg","per_qty"]' => [['2025-01-01', 100.0, 1]]];
        $lookup = new PriceLookup(new PriceHistory(fn (string $key) => $data[$key] ?? []), [['date' => '2025-04-01', 'rate' => 10, 'brand' => '']]);
        $row = ['sec' => 'paper', 'name' => '架空紙', 'ban' => '菊', 'thick' => '90kg'];

        $got = $lookup->unitPrice($row, 'A4', '2026-01-01');

        $this->assertEqualsWithDelta(110.0, $got['price'], 1e-9);
        $this->assertSame(['percent' => 10.0, 'base' => 100.0, 'date' => '2025-01-01'], $got['hike']);
        $this->assertArrayNotHasKey('hike', $lookup->unitPrice($row, 'A4', '2025-04-01'));
    }
}
