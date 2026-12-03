<?php

namespace App\Services\WeeklySchedule;

use App\Models\Team;
use App\Models\User;
use App\Models\WeeklySchedule\WeeklyScheduleRow;
use App\Models\WeeklySchedule\WeeklyScheduleTeam;
use Illuminate\Support\Collection;

/**
 * 週間スケジュールの権限判定（WSCHED_PLAN1.md §2・§5。2026-12-03 確定）。
 *
 *  - 閲覧: 情報出版の正社員・契約社員 / Admin / SuperAdmin。3チームすべて閲覧できる
 *          （暫定: config('weekly_schedule.superadmin_only') が true の間は SuperAdmin のみ）
 *  - 編集: メンバー=自分が担当の行だけ / チームのリーダー・サブリーダー=自チームの全行 /
 *          情報出版のリーダー・サブリーダー=3チームすべて / SuperAdmin=全て。Admin は閲覧のみ
 */
class WeeklyScheduleAccess
{
    public const DEPARTMENT_NAME = '情報出版';

    /** 表示・編集の対象になる雇用区分（派遣・外注は対象外） */
    public const EMPLOYMENT_TYPES = ['regular', 'contract'];

    /** サン・ブレーンの社員か */
    private static function isSunBrain(User $user): bool
    {
        return $user->company?->company_type === 'sunbrain';
    }

    /** 情報出版の正社員・契約社員か（表示対象の本人条件） */
    public static function isEligibleMember(User $user): bool
    {
        return self::isSunBrain($user)
            && $user->department?->name === self::DEPARTMENT_NAME
            && in_array($user->employment_type, self::EMPLOYMENT_TYPES, true);
    }

    /** 機能を使えるか（画面・タブを出すか） */
    public static function canView(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }
        // 動作確認が済むまでの暫定: SuperAdmin だけに公開（config/weekly_schedule.php）
        if (config('weekly_schedule.superadmin_only')) {
            return false;
        }
        if ($user->isAdmin()) {
            return self::isSunBrain($user);
        }

        return self::isEligibleMember($user);
    }

    private static function isLeaderOf(User $user, ?Team $team): bool
    {
        if (! $team) {
            return false;
        }

        return (int) $team->leader_id === $user->id
            || $team->subLeaders()->where('users.id', $user->id)->exists();
    }

    /** 情報出版（部署チーム）のリーダー・サブリーダー、または SuperAdmin ＝ 3チームすべて編集できる */
    public static function isScheduleAdmin(User $user): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }
        if (! self::isEligibleMember($user)) {
            return false;
        }
        $deptTeam = Team::where('team_type', 'department')
            ->where('name', self::DEPARTMENT_NAME)
            ->where('company_id', $user->company_id)
            ->first();

        return self::isLeaderOf($user, $deptTeam);
    }

    /** そのチームの行を全て編集できる立場か（情報出版の管理者 / チームのリーダー・サブリーダー） */
    public static function canManageTeam(User $user, Team $team): bool
    {
        if (self::isScheduleAdmin($user)) {
            return true;
        }

        return self::isEligibleMember($user) && self::isLeaderOf($user, $team);
    }

    /** 閲覧できるチーム（並び順つき）。権限が無ければ空 */
    public static function visibleTeams(User $user): Collection
    {
        if (! self::canView($user)) {
            return collect();
        }

        return WeeklyScheduleTeam::with('team:id,name,leader_id,company_id')
            ->orderBy('sort_order')
            ->get()
            ->pluck('team')
            ->filter()
            ->values();
    }

    public static function isScheduleTeam(Team $team): bool
    {
        return WeeklyScheduleTeam::where('team_id', $team->id)->exists();
    }

    /** そのチームの担当候補（正社員・契約社員のメンバー。ユーザー設定の並び順、0 は末尾） */
    public static function assignees(Team $team): Collection
    {
        return $team->users()
            ->whereIn('users.employment_type', self::EMPLOYMENT_TYPES)
            ->orderByRaw('CASE WHEN users.sort_order = 0 THEN 999999 ELSE users.sort_order END')
            ->orderBy('users.id')
            ->get(['users.id', 'users.name', 'users.sort_order']);
    }

    /** 行を編集・削除してよいか（メンバーは自分が担当の行のみ） */
    public static function canEditRow(User $user, WeeklyScheduleRow $row): bool
    {
        if (! $row->team) {
            return false;
        }
        if (self::canManageTeam($user, $row->team)) {
            return true;
        }

        return (int) $row->user_id === $user->id
            && self::isEligibleMember($user)
            && $row->team->users()->where('users.id', $user->id)->exists();
    }

    /** そのチームに、その担当で行を追加してよいか（メンバーは担当＝自分に固定） */
    public static function canCreateFor(User $user, Team $team, int $assigneeId): bool
    {
        if (! self::isScheduleTeam($team)) {
            return false;
        }
        // 担当は、そのチームの正社員・契約社員のメンバーに限る
        if (! self::assignees($team)->contains('id', $assigneeId)) {
            return false;
        }
        if (self::canManageTeam($user, $team)) {
            return true;
        }

        return $assigneeId === $user->id && self::isEligibleMember($user);
    }
}
