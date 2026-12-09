<?php

namespace Database\Seeders;

use App\Models\Changelog;
use Illuminate\Database\Seeder;

class PersonalCalendarYearChangelogSeeder extends Seeder
{
    public function run(): void
    {
        Changelog::updateOrCreate(['version' => 'personal-calendar-year-scroll-1'], [
            'title' => 'Userカレンダーを年間スクロールに対応',
            'released_at' => '2026-12-09',
            'summary' => '「月」タブで月や年をまたいでスクロールできます。年月を選んで移動し、「今日」で現在へ戻れます。',
            'body' => '<section class="cl-feature"><h3>年間スクロール</h3><ul><li>週を縦にスクロールして隣の月や年へ移動できます。</li><li>日付を押すとその日の予定、日付メモ、TODOが開きます。</li><li>当日一覧を閉じても、見ていた週の位置が保たれます。</li></ul></section>',
        ]);
    }
}
