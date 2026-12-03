<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\WeeklySchedule\WeeklyScheduleRow;
use App\Models\WeeklySchedule\WeeklyScheduleTeam;
use App\Services\WeeklySchedule\WeeklyScheduleAccess;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Excel（週間スケジュール）の取り込み（1回限り。WSCHED_PLAN1.md §8）。
 * Excel から抽出した JSON（z_instructions/wsched_import/extract.py）を、担当者の所属チームで振り分け直して登録する。
 * ファイルの区分（制作／矢山G／鈴木G）は無視する。必ず先に --dry-run で内容を確認すること。
 */
class WeeklyScheduleImport extends Command
{
    protected $signature = 'weekly-schedule:import
        {rows : 抽出済みの行 JSON のパス}
        {--map= : Excel の担当者名 → SB のユーザー名の対応 JSON のパス}
        {--week=2026-11-30 : 載せる週（月曜日 Y-m-d）}
        {--dry-run : 登録せず、振り分け結果だけを表示する}';

    protected $description = '週間スケジュールの Excel（抽出済み JSON）を、チーム所属で振り分けて取り込む';

    public function handle(): int
    {
        $rows = json_decode((string) @file_get_contents($this->argument('rows')), true);
        $map = json_decode((string) @file_get_contents((string) $this->option('map')), true);
        if (! is_array($rows) || ! is_array($map)) {
            $this->error('rows または --map の JSON を読み込めません。');

            return self::FAILURE;
        }
        $week = \Carbon\Carbon::createFromFormat('Y-m-d', $this->option('week'), 'Asia/Tokyo')->startOfDay();
        if (! $week->isMonday()) {
            $this->error('--week は月曜日を指定してください。');

            return self::FAILURE;
        }
        $weekStr = $week->toDateString();

        // 担当者名 → [ユーザー, チーム]（対象3チームのメンバーのうち正社員・契約社員。名前は完全一致）
        $resolved = [];
        $problems = [];
        $teams = WeeklyScheduleTeam::with('team')->orderBy('sort_order')->get()->pluck('team')->filter();
        foreach ($map as $excelName => $sbName) {
            $hits = [];
            foreach ($teams as $team) {
                $u = WeeklyScheduleAccess::assignees($team)->firstWhere('name', $sbName);
                if ($u) {
                    $hits[] = [$u, $team];
                }
            }
            if (count($hits) !== 1) {
                $problems[] = "「{$excelName}」→「{$sbName}」: " . (count($hits) === 0 ? '対象チームの正社員・契約社員に見つかりません' : '複数チームに所属しています');
                continue;
            }
            $resolved[$excelName] = $hits[0];
        }

        $plan = [];      // team_id => [user_id => [row,...]]
        $unmapped = [];
        $skipped = 0;
        foreach ($rows as $r) {
            if (trim($r['client'] ?? '') === '' && trim($r['item'] ?? '') === '') {
                $skipped++; // 空行（メモ・区切りの切れ端）
                continue;
            }
            $who = trim($r['who'] ?? '');
            if (! isset($resolved[$who])) {
                $unmapped[] = "{$r['file']} 行{$r['row']} 担当「{$who}」 {$r['client']} / {$r['item']}";
                continue;
            }
            [$u, $team] = $resolved[$who];
            $plan[$team->id][$u->id][] = $r;
        }

        // 既に行がある週・チームには取り込まない（二重登録防止）
        foreach (array_keys($plan) as $teamId) {
            if (WeeklyScheduleRow::where('team_id', $teamId)->whereDate('week_start', $weekStr)->exists()) {
                $problems[] = "チームID {$teamId} は {$weekStr} の週に既に行があります（二重登録を避けるため中止）";
            }
        }

        $this->info("週: {$weekStr}（月）" . ($this->option('dry-run') ? '  [dry-run: 登録しません]' : ''));
        foreach ($teams as $team) {
            $count = collect($plan[$team->id] ?? [])->flatten(1)->count();
            $this->line("■ {$team->name}: {$count} 件");
            foreach ($plan[$team->id] ?? [] as $uid => $list) {
                $this->line('    ' . User::find($uid)->name . ': ' . count($list) . ' 件');
            }
        }
        $this->line("空行として除外: {$skipped} 件");
        foreach ($unmapped as $m) {
            $this->warn('未振り分け: ' . $m);
        }
        foreach ($problems as $m) {
            $this->error($m);
        }
        if ($problems) {
            return self::FAILURE;
        }
        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }
        if ($unmapped && ! $this->confirm('未振り分けの行は取り込まれません。続行しますか？')) {
            return self::FAILURE;
        }

        $total = 0;
        DB::transaction(function () use ($plan, $teams, $weekStr, &$total) {
            foreach ($plan as $teamId => $byUser) {
                $team = $teams->firstWhere('id', $teamId);
                foreach ($byUser as $uid => $list) {
                    foreach (array_values($list) as $i => $r) {
                        $sales = trim($r['sales'] ?? '');
                        WeeklyScheduleRow::create([
                            'company_id' => $team->company_id,
                            'team_id' => $teamId,
                            'week_start' => $weekStr,
                            'user_id' => $uid,
                            'client_name' => trim($r['client'] ?? ''),
                            'item_name' => trim($r['item'] ?? ''),
                            'is_new' => (bool) ($r['new'] ?? false),
                            'sales_rep_name' => ($sales === '' || $sales === 'ー' || $sales === '－') ? null : $sales,
                            'page_count' => trim($r['pages'] ?? '') === '' ? null : trim($r['pages']),
                            'note' => trim($r['note'] ?? '') === '' ? null : trim($r['note']),
                            'sort_order' => $i + 1,
                        ]);
                        $total++;
                    }
                }
            }
        });
        $this->info("取り込み完了: {$total} 件");

        return self::SUCCESS;
    }
}
