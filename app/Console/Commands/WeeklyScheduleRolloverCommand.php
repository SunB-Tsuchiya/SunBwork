<?php

namespace App\Console\Commands;

use App\Services\WeeklySchedule\WeeklyScheduleRollover;
use Carbon\Carbon;
use Illuminate\Console\Command;

/** 週間スケジュールの週替わりコピー（routes/console.php で毎週月曜に実行） */
class WeeklyScheduleRolloverCommand extends Command
{
    protected $signature = 'weekly-schedule:rollover
        {--week= : コピー先の週（月曜日 Y-m-d）。省略時は今週（日本時間）}
        {--next : コピー先を来週にする（水曜夜の定期実行用）}
        {--dry-run : 登録せず、件数だけを表示する}';

    protected $description = '週間スケジュールを、直前の週の内容から新しい週へコピーする（まだ行がない担当者の分だけ）';

    public function handle(WeeklyScheduleRollover $rollover): int
    {
        $week = $this->option('week')
            ? Carbon::createFromFormat('Y-m-d', $this->option('week'), 'Asia/Tokyo')->startOfDay()
            : Carbon::now('Asia/Tokyo')->startOfWeek(Carbon::MONDAY);
        if ($this->option('next') && ! $this->option('week')) {
            $week->addWeek();
        }
        if (! $week->isMonday()) {
            $this->error('--week は月曜日を指定してください。');

            return self::FAILURE;
        }

        $this->info('コピー先の週: ' . $week->toDateString() . ($this->option('dry-run') ? '  [dry-run: 登録しません]' : ''));
        foreach ($rollover->run($week, (bool) $this->option('dry-run')) as $r) {
            $from = $r['source_week'] ?? 'なし';
            $this->line("■ {$r['team']}: コピー元 {$from} / {$r['copied']} 件");
        }

        return self::SUCCESS;
    }
}
