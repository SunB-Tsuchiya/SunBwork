<?php

namespace Database\Seeders;

use App\Models\Changelog;
use Illuminate\Database\Seeder;

class PersonalCalendarPlannerChangelogSeeder extends Seeder
{
    public function run(): void
    {
        Changelog::updateOrCreate(['version' => 'personal-calendar-planner-1'], [
            'title' => '個人カレンダーの月間表示を拡張',
            'released_at' => '2026-12-07',
            'summary' => '月間を広く表示し、日付から当日の予定を開けるようになりました。項目ごとの月間表示は、このブラウザーに保存されます。',
            'body' => '<section class="cl-feature"><h3>月間カレンダー</h3><ul><li>日付または「ほか○件」を押すと、その日の予定が開きます。</li><li>項目ごとに、月間に表示するか選べます。</li><li>個人カレンダーの試用対象者は、日付メモや期限付きTODOをその日に追加できます。</li></ul></section>',
        ]);
    }
}
