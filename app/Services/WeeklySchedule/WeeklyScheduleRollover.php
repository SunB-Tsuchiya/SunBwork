<?php

namespace App\Services\WeeklySchedule;

use App\Models\Team;
use App\Models\WeeklySchedule\WeeklyScheduleRow;
use App\Models\WeeklySchedule\WeeklyScheduleTeam;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * 週替わりの自動コピー（毎週月曜に定期実行。画面の「前週からコピー」とは別で、権限に関係なく全員分を作る）。
 *
 *  - コピー元はチームごとの「直前にデータがある週」
 *  - 担当者ごとに判定し、新しい週にまだ1行もない人の分だけコピーする（何度実行しても重複しない。
 *    先に翌週の行を入力した人がいても、他の人の分はコピーされる）
 *  - 現在の担当候補（チームの正社員・契約社員）にいない人の行はコピーしない
 *  - 備考・★もコピーする。最終更新日時・更新者は元の行のまま（今週まだ更新していない行が分かるように）
 */
class WeeklyScheduleRollover
{
    /**
     * @param  Carbon  $target  コピー先の週（月曜日）
     * @return array<int, array{team: string, source_week: ?string, copied: int}>
     */
    public function run(Carbon $target, bool $dryRun = false): array
    {
        $teams = WeeklyScheduleTeam::with('team')->orderBy('sort_order')->get()->pluck('team')->filter();

        return $teams->map(fn (Team $team) => DB::transaction(fn () => $this->runTeam($team, $target->toDateString(), $dryRun)))
            ->values()->all();
    }

    private function runTeam(Team $team, string $target, bool $dryRun): array
    {
        $source = WeeklyScheduleRow::where('team_id', $team->id)->whereDate('week_start', '<', $target)->max('week_start');
        if (! $source) {
            return ['team' => $team->name, 'source_week' => null, 'copied' => 0];
        }
        $source = substr((string) $source, 0, 10);

        $assigneeIds = WeeklyScheduleAccess::assignees($team)->pluck('id')->all();
        $filled = WeeklyScheduleRow::where('team_id', $team->id)->whereDate('week_start', $target)->pluck('user_id')->unique()->all();
        $rows = WeeklyScheduleRow::where('team_id', $team->id)->whereDate('week_start', $source)
            ->whereIn('user_id', array_diff($assigneeIds, $filled))
            ->orderBy('user_id')->orderBy('sort_order')->orderBy('id')->get();

        if (! $dryRun) {
            foreach ($rows as $row) {
                $copy = $row->replicate();
                $copy->week_start = $target;
                // 自動コピーは内容を変えていないので、最終更新の日時と更新者を引き継ぐ
                $copy->timestamps = false;
                $copy->created_at = now();
                $copy->updated_at = $row->updated_at;
                $copy->save();
            }
        }

        return ['team' => $team->name, 'source_week' => $source, 'copied' => $rows->count()];
    }
}
