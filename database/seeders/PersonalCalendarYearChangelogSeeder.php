<?php

namespace Database\Seeders;

use App\Models\Changelog;
use Illuminate\Database\Seeder;

class PersonalCalendarYearChangelogSeeder extends Seeder
{
    public function run(): void
    {
        Changelog::updateOrCreate(['version' => 'personal-calendar-year-scroll-1'], [
            'title' => 'Userカレンダーの年間スクロールと個人TODOの公開',
            'released_at' => '2026-12-09',
            'summary' => 'Userカレンダーの「月」タブから月や年をまたいでスクロールできます。個人TODO、個人予定、日付メモを所属会社のある利用者が本人用として使えるようになりました。',
            'body' => '<section class="cl-feature"><h3>カレンダーと個人TODO</h3><ul><li>「月」タブで月や年をまたいでスクロールできます。年月を指定して移動でき、「今日」で現在に戻ります。</li><li>日付を押すとその日の予定が開きます。「＋追加」から日付メモや期限付きTODOを登録できます。</li><li>「個人TODO」では期限未定のタスク、チェック項目、繰り返しを管理できます。個人の予定とTODOは本人だけが閲覧・編集できます。</li></ul></section>',
        ]);
    }
}
