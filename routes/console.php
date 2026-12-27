<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('ghost:cleanup')->daily();

// マイジョブ（自己割当）で日付を過ぎたものを毎日深夜0:05に自動完了
Schedule::command('auto-complete:my-jobs')->dailyAt('00:05')->timezone('Asia/Tokyo');

// AIサマリーのディスパッチを5分毎に実行
Schedule::command('ai:dispatch-summaries')->everyFiveMinutes();

// 予定表: 当日の朝まとめ通知を毎朝8:00に登録
Schedule::command('schedule:send-notifications')->dailyAt('08:00');

// 本番DBバックアップ: 毎日 0:00（管理している全DBを、DBごとに1ファイルで上書き）
Schedule::command('backup:database')->dailyAt('00:00')->timezone('Asia/Tokyo')->withoutOverlapping();
// 週間バックアップ: 月曜 0:00（今週分と前週分の2世代。異常時に1週間以上前へ戻るための保険）
Schedule::command('backup:database --weekly')->weeklyOn(1, '00:00')->timezone('Asia/Tokyo')->withoutOverlapping();

// 売上分析Excel取込のプレビューキャッシュ（期限切れファイル）を毎時削除・容量をログ記録
Schedule::command('sales:prune-preview-cache')->hourly();

// Clerkの定期予定を毎日補充（画面表示時にも補充する）
Schedule::command('clerk:generate-schedules')->dailyAt('00:15')->timezone('Asia/Tokyo')->withoutOverlapping();

// Durable retry for the separate MGinbon DB after trial MyJob completion.
Schedule::command('work-jobs:sync-completions')->everyMinute()->withoutOverlapping();

// ポートフォリオ: アップ途中・変換途中・失敗のまま残った作品（24時間経過）を実体ファイルごと毎時削除
Schedule::command('portfolio:prune-stale')->hourly()->withoutOverlapping();

// 週間スケジュール（情報出版）: 毎週月曜 0:20 に、直前の週の内容を今週へコピーする（まだ行がない担当者の分だけ）
// 翌週分の土台（今週のコピー）は、毎週水曜 0:20 にだけ作る（木・金に翌週分を書く運用のため。月曜には作らない＝書き換えた内容を上書きしない）
Schedule::command('weekly-schedule:rollover --next')->weeklyOn(3, '00:20')->timezone('Asia/Tokyo')->withoutOverlapping();
