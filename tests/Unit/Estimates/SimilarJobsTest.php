<?php

namespace Tests\Unit\Estimates;

use App\Services\SunA\Sales\Estimates\KeyRules;
use App\Services\SunA\Sales\Estimates\PriceHike;
use App\Services\SunA\Sales\Estimates\SimilarJobs;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

// DBを使わない。値は架空。
class SimilarJobsTest extends TestCase
{
    private function job(int $id, array $over = []): array
    {
        $line = ['sec' => 'finishing', 'name' => '埼玉県', 'mode' => 'g_n', 'colors' => 0.0, 'extra' => 0.0, 'units' => 0.0, 't' => 0.0,
            'quantity' => 0.0, 'reams' => 0.0, 'price' => 100.0, 'amount' => 250.0, 'remark' => ''];

        return $over + ['id' => $id, 'date' => '2025-01-01', 'size' => 'A4', 'copies' => 1000, 'color' => '4c', 'title' => "仕事{$id}",
            'finishing' => '中綴じ', 'freight' => 0.0, 'adjust' => 0.0, 'ok' => 1, 'lines' => [$line], 'dropped' => 0];
    }

    public function test_closer_job_comes_first_and_lines_are_refitted(): void
    {
        $jobs = new SimilarJobs([1 => $this->job(1, ['size' => 'B2']), 2 => $this->job(2)]);

        $found = $jobs->search('A4', 1000);
        $this->assertSame([2, 1], array_column($found, 'id'));
        $this->assertSame(250, $found[0]['total']);

        $line = $jobs->detail(2)['lines'][0];
        $this->assertSame(['per_unit', 2.5, '埼玉'], [$line['mode'], $line['quantity'], $line['dest']]);
        $this->assertNull($jobs->detail(9));
    }

    public function test_paper_spec(): void
    {
        $this->assertSame(['菊', '90kg'], KeyRules::paperSpec('菊判　90 kg'));
        $this->assertSame(['', ''], KeyRules::paperSpec('不明'));
    }

    public function test_price_hike_input_is_checked_and_sorted(): void
    {
        $clean = PriceHike::clean([['date' => '2026-01-01', 'rate' => '5'], ['date' => '2025-01-01', 'rate' => 10, 'brand' => ' コート ']]);
        $this->assertSame(['2025-01-01', 'コート', 5.0], [$clean[0]['date'], $clean[0]['brand'], $clean[1]['rate']]);

        $this->expectException(InvalidArgumentException::class);
        PriceHike::clean([['date' => '2025-02-30', 'rate' => 5]]);
    }
}
