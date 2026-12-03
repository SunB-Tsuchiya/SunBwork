<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Models\WeeklySchedule\WeeklyScheduleTeam;
use Illuminate\Database\Seeder;

/** 週間スケジュールの対象チームを登録する（チーム名で検索。何度実行しても同じ結果） */
class WeeklyScheduleTeamSeeder extends Seeder
{
    public function run(): void
    {
        foreach (['鈴木チーム', '矢山チーム', '土屋チーム'] as $i => $name) {
            $team = Team::where('name', $name)->where('team_type', 'unit')->first();
            if (! $team) {
                $this->command?->warn("チームが見つかりません: {$name}");
                continue;
            }
            WeeklyScheduleTeam::updateOrCreate(['team_id' => $team->id], ['sort_order' => $i + 1]);
        }
    }
}
