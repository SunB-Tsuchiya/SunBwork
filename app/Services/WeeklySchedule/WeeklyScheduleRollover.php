<?php

namespace App\Services\WeeklySchedule;

use App\Models\Team;
use App\Models\WeeklySchedule\WeeklyScheduleRow;
use App\Models\WeeklySchedule\WeeklyScheduleTeam;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 週替わりの自動コピー（毎週月曜 0:20 と、水曜夜に翌週分を作る定期実行。画面の「前週からコピー」とは別で、権限に関係なく全員分を作る）。
 *
 *  - コピー元は、対象週より前で「全チームを通じて直前にデータがある週」
 *  - 担当者ごとに判定し、新しい週にまだ1行もない人（どのチームでも）の分だけコピーする
 *    （何度実行しても重複しない。先に翌週の行を入力した人がいても、他の人の分はコピーされる）
 *  - コピー先は「その人の現在のチーム」。チームが変わっていれば、コピー元の週のチームに関係なく新しいチームへ入る
 *  - 現在の担当候補（チームの正社員・契約社員）にいない人の行はコピーしない
 *  - 備考・★もコピーする。最終更新日時・更新者は元の行のまま（今週まだ更新していない行が分かるように）
 *
 * チーム変更への追従（realign）: 今週以降の行は、その人の現在のチームへ付け替える。過去の週はそのときのチームのまま残す。
 */
class WeeklyScheduleRollover
{
    /** @return Collection<int, Team> 対象チーム（並び順どおり） */
    private function scheduleTeams(): Collection
    {
        return WeeklyScheduleTeam::with('team')->orderBy('sort_order')->get()->pluck('team')->filter()->values();
    }

    /**
     * @param  Carbon  $target  コピー先の週（月曜日）
     * @return array<int, array{team: string, source_week: ?string, copied: int}>
     */
    public function run(Carbon $target, bool $dryRun = false): array
    {
        return DB::transaction(function () use ($target, $dryRun) {
            $weekStr = $target->toDateString();
            // チーム変更が先に反映されるよう、コピーの前に今週以降の行を付け替える
            if (! $dryRun) {
                $this->realign($target->copy()->min(Carbon::now('Asia/Tokyo')->startOfWeek(Carbon::MONDAY)->startOfDay()));
            }
            $teams = $this->scheduleTeams();
            $teamIds = $teams->pluck('id')->all();

            $source = WeeklyScheduleRow::whereIn('team_id', $teamIds)->whereDate('week_start', '<', $weekStr)->max('week_start');
            $source = $source ? substr((string) $source, 0, 10) : null;
            $filled = $source === null ? [] : WeeklyScheduleRow::whereIn('team_id', $teamIds)->whereDate('week_start', $weekStr)->pluck('user_id')->unique()->all();

            $owner = $this->ownerMap($teams);

            return $teams->map(fn (Team $team) => $this->runTeam($team, $teamIds, $owner, $weekStr, $source, $filled, $dryRun))->values()->all();
        });
    }

    /** @return array<int, array<int, int>> 担当者ID => 所属している対象チームのIDの一覧（並び順どおり） */
    private function ownerMap(Collection $teams): array
    {
        $owner = [];
        foreach ($teams as $team) {
            foreach (WeeklyScheduleAccess::assignees($team) as $u) {
                $owner[$u->id][] = $team->id;
            }
        }

        return $owner;
    }

    private function runTeam(Team $team, array $teamIds, array $owner, string $target, ?string $source, array $filled, bool $dryRun): array
    {
        if ($source === null) {
            return ['team' => $team->name, 'source_week' => null, 'copied' => 0];
        }

        $assigneeIds = array_keys(array_filter($owner, fn (array $ids) => in_array($team->id, $ids, true)));
        $rows = WeeklyScheduleRow::whereIn('team_id', $teamIds)->whereDate('week_start', $source)
            ->whereIn('user_id', array_diff($assigneeIds, $filled))
            ->orderBy('user_id')->orderBy('team_id')->orderBy('sort_order')->orderBy('id')->get()
            // 複数のチームに所属する人の行は、1つのチームにだけコピーする（全チームに入れると二重になる）。
            // コピー元のチームに今も所属していればそのチーム、いなければ並び順で最初の所属チーム
            ->filter(fn (WeeklyScheduleRow $r) => (in_array($r->team_id, $owner[$r->user_id], true) ? $r->team_id : $owner[$r->user_id][0]) === $team->id)
            ->values();

        if (! $dryRun) {
            foreach ($rows as $row) {
                $copy = $row->replicate();
                $copy->week_start = $target;
                $copy->team_id = $team->id;
                // 自動コピーは内容を変えていないので、最終更新の日時と更新者を引き継ぐ
                $copy->timestamps = false;
                $copy->created_at = now();
                $copy->updated_at = $row->updated_at;
                $copy->save();
            }
        }

        return ['team' => $team->name, 'source_week' => $source, 'copied' => $rows->count()];
    }

    /**
     * 今週以降（$from の週から）の行を、担当者の現在のチームへ付け替える。過去の週は触らない。
     * 現在のチームが1つに決まらない人（どのチームにもいない／複数のチームにいる）の行は動かさない（元メンバーとして残る）。
     *
     * @return int 付け替えた行数
     */
    public function realign(Carbon $from): int
    {
        $teams = $this->scheduleTeams();
        $owner = $this->ownerMap($teams);
        $moved = 0;
        $rows = WeeklyScheduleRow::whereIn('team_id', $teams->pluck('id')->all())
            ->whereDate('week_start', '>=', $from->toDateString())
            ->orderBy('week_start')->orderBy('user_id')->orderBy('sort_order')->orderBy('id')->get();

        foreach ($rows->groupBy(fn ($r) => $r->user_id . '|' . substr((string) $r->week_start, 0, 10)) as $list) {
            $uid = $list->first()->user_id;
            if (count($owner[$uid] ?? []) !== 1) {
                continue;
            }
            $dest = $owner[$uid][0];
            $stray = $list->where('team_id', '!=', $dest)->values();
            if ($stray->isEmpty()) {
                continue;
            }
            // 移動先に同じ週の同じ人の行が既にあれば、その後ろに並べる
            $order = (int) WeeklyScheduleRow::where('team_id', $dest)->whereDate('week_start', $list->first()->week_start)
                ->where('user_id', $uid)->max('sort_order');
            foreach ($stray as $r) {
                // 最終更新日時・更新者は動かさない（内容は変わっていない）
                $r->timestamps = false;
                $r->team_id = $dest;
                $r->sort_order = ++$order;
                $r->save();
                $moved++;
            }
        }

        return $moved;
    }
}
