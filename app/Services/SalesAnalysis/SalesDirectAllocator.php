<?php

namespace App\Services\SalesAnalysis;

/**
 * 独自受注の金額（B の受注額）を、どの部署の売上にするかを決める（SBDIRECT_PLAN1.md §4.2）。
 * 手がかりは A（作業明細）の、部署ごとの受注金額だけ。どの場合も、割り当てた金額の合計は B の受注額と一致する。
 */
class SalesDirectAllocator
{
    /** 制作（オフセット用の製版・刷版）。独自の案件の主担当にはならないので、金額の手がかりがないときは外して考える */
    private const PRODUCTION = 'production';

    /**
     * @param  array<string, float>  $amountsByDepartment  A にある部署 => その部署の受注金額（なければ 0）
     * @return array<string, float> 部署キー（決められなければ部署未定） => 金額
     */
    public function allocate(float $orderAmount, array $amountsByDepartment): array
    {
        if ($amountsByDepartment === []) {
            return [SalesDepartments::UNASSIGNED => $orderAmount];
        }
        if (count($amountsByDepartment) === 1) {
            return [array_key_first($amountsByDepartment) => $orderAmount];
        }

        $priced = array_filter($amountsByDepartment, fn ($v) => abs($v) > 0.001);

        if ($priced === []) {
            $others = array_diff(array_keys($amountsByDepartment), [self::PRODUCTION]);

            return [count($others) === 1 ? reset($others) : SalesDepartments::UNASSIGNED => $orderAmount];
        }

        arsort($priced);
        $main = array_key_first($priced);
        // マイナスが混ざると比率に意味がないので、最も大きい部署に全額を付ける
        if (count($priced) === 1 || min($priced) < 0) {
            return [$main => $orderAmount];
        }

        $total = array_sum($priced);
        $result = [];
        foreach ($priced as $key => $amount) {
            if ($key !== $main) {
                $result[$key] = round($orderAmount * $amount / $total);
            }
        }
        // 端数は最も大きい部署が受け持つ
        $result = [$main => $orderAmount - array_sum($result)] + $result;

        // 按分して0円になった部署には受注を作らない
        return array_filter($result, fn ($v, $k) => $k === $main || abs($v) > 0.001, ARRAY_FILTER_USE_BOTH);
    }
}
