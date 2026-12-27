<?php

namespace Tests\Unit\Estimates;

use App\Services\SunA\Sales\Estimates\PriceHistory;
use PHPUnit\Framework\TestCase;

// DBを使わない(実績は配列で渡す)。値は架空。
class PriceHistoryTest extends TestCase
{
    private function history(): PriceHistory
    {
        $data = [
            '["plate","版A/B"]' => [['2025-01-01', 100.0, 1], ['2025-02-01', 300.0, 2], ['2025-03-01', 200.0, 3], ['2025-04-01', 300.0, 4], ['2025-05-01', 200.0, 5]],
            '["regime","機械",null]' => [['2025-01-01', 'lt', 1], ['2025-02-01', 'ge', 2]],
        ];

        return new PriceHistory(fn (string $key) => $data[$key] ?? []);
    }

    public function test_median_uses_only_earlier_records(): void
    {
        $got = $this->history()->lookup([['plate', '版A/B']], '2025-04-01');

        $this->assertSame([200.0, 150.0, 250.0, 3], [$got['price'], $got['low'], $got['high'], $got['count']]);
    }

    public function test_falls_back_to_the_next_key(): void
    {
        $got = $this->history()->lookup([['plate', 'なし'], ['plate', '版A/B']], '2026-01-01', 1, 'last');

        $this->assertSame([200.0, ['plate', '版A/B']], [$got['price'], $got['key']]);
    }

    public function test_mode_prefers_the_newer_value_on_a_tie(): void
    {
        $this->assertSame(200.0, $this->history()->lookup([['plate', '版A/B']], '2026-01-01', 5, 'mode')['price']);
        $this->assertSame('ge', $this->history()->lookup([['regime', '機械', null]], '2026-01-01', 20, 'mode')['price']);
    }

    public function test_returns_null_without_records(): void
    {
        $this->assertNull($this->history()->lookup([['plate', '版A/B']], '2025-01-01'));
    }
}
