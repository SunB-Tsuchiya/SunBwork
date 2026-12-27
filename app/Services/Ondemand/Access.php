<?php

namespace App\Services\Ondemand;

use App\Models\Department;
use App\Models\Ondemand\OndemandAccessSetting;
use App\Models\Ondemand\OndemandViewer;
use Illuminate\Database\QueryException;

/**
 * オンデマンドを誰が使えるか。
 * manage = 登録や変更ができる / view = 見るだけ / null = 表示しない
 */
class Access
{
    public const MANAGE = 'manage';
    public const VIEW = 'view';

    public static function level($user): ?string
    {
        // 全画面の共有値で呼ぶので、表がまだない・読めないときもサイト全体は止めない
        try {
            return self::resolve($user);
        } catch (QueryException $e) {
            report($e);

            return null;
        }
    }

    private static function resolve($user): ?string
    {
        if (! $user) {
            return null;
        }
        // SuperAdmin は、非表示にしていても使える
        if ($user->isSuperAdmin()) {
            return self::MANAGE;
        }
        if ($user->company?->company_type !== 'sunbrain') {
            return null;
        }
        $selected = fn (): bool => OndemandViewer::where('company_id', $user->company_id)->where('user_id', $user->id)->exists();
        // 非表示の間は、表で選んだ人だけが使える(公開前の確認用)。Admin は登録や変更もでき、ほかの人は見るだけ
        if (! OndemandAccessSetting::where('company_id', $user->company_id)->where('enabled', true)->exists()) {
            if (! $selected() || ($user->isAdmin() === false && self::belongs($user))) {
                return null;
            }

            return $user->isAdmin() ? self::MANAGE : self::VIEW;
        }
        if (self::belongs($user)) {
            return self::MANAGE;
        }

        return $selected() ? self::VIEW : null;
    }

    /** 所属や役割で使える人(会社の Admin / オンデマンド部署) */
    public static function belongs($user): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        $department = Department::find($user->department_id);

        return $department && $department->isOndemand() && (int) $department->company_id === (int) $user->company_id;
    }
}
