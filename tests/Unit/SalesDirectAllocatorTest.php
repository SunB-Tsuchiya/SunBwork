<?php

namespace Tests\Unit;

use App\Services\SalesAnalysis\SalesDirectAllocator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** 独自受注の金額を、どの部署の売上にするか（SBDIRECT_PLAN1.md §4.2） */
class SalesDirectAllocatorTest extends TestCase
{
    public static function cases(): array
    {
        return [
            '1部署だけ' => [1000, ['ondemand' => 0], ['ondemand' => 1000]],
            '1部署だけ（制作）' => [1000, ['production' => 0], ['production' => 1000]],
            '金額は1部署' => [1000, ['planning' => 700, 'production' => 0], ['planning' => 1000]],
            '金額が複数部署は比率で分ける' => [1000, ['planning' => 300, 'ondemand' => 100], ['planning' => 750, 'ondemand' => 250]],
            '端数は大きい部署が受け持つ' => [1000, ['planning' => 200, 'ondemand' => 100], ['planning' => 667, 'ondemand' => 333]],
            '按分して0円の部署には付けない' => [1, ['planning' => 1000, 'ondemand' => 1], ['planning' => 1]],
            '金額なし・制作ともう1部署' => [1000, ['production' => 0, 'ondemand' => 0], ['ondemand' => 1000]],
            '金額なし・企画とオンデマンド' => [1000, ['planning' => 0, 'ondemand' => 0], ['unassigned' => 1000]],
            '金額なし・3部署' => [1000, ['planning' => 0, 'production' => 0, 'ondemand' => 0], ['unassigned' => 1000]],
            '明細なし' => [1000, [], ['unassigned' => 1000]],
            'マイナスが混ざるときは大きい部署へ全額' => [1000, ['planning' => 500, 'ondemand' => -100], ['planning' => 1000]],
            '受注額が0円' => [0, ['planning' => 0], ['planning' => 0]],
        ];
    }

    #[DataProvider('cases')]
    public function test_allocation_always_adds_up_to_the_order_amount(float $amount, array $departments, array $expected): void
    {
        $result = (new SalesDirectAllocator())->allocate($amount, $departments);

        $this->assertEquals($expected, $result);
        $this->assertEquals($amount, array_sum($result));
    }
}
