<?php

namespace App\Support\SunA\Sales;

use App\Models\SunA\Sales\EstimateMember;
use App\Models\User;
use Illuminate\Database\QueryException;

/**
 * サンエー印刷の見積を使えるか。
 * SuperAdmin がユーザーごとに決めた人だけ(所属部署は問わない)。SuperAdmin はサンエー印刷に切り替えていれば使える。
 */
class EstimateAccess
{
    public static function canUse(?User $user): bool
    {
        if ($user === null || ! ReportAccess::inEligibleCompany($user)) {
            return false;
        }
        if ($user->isSuperAdmin()) {
            return true;
        }
        // 全画面の共有値でも呼ぶので、表がまだないときもサイト全体は止めない
        try {
            return EstimateMember::where('user_id', $user->id)->where('company_id', $user->company_id)->exists();
        } catch (QueryException $e) {
            report($e);

            return false;
        }
    }
}
