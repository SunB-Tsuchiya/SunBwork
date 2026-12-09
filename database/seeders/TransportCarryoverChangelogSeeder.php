<?php

namespace Database\Seeders;

use App\Models\Changelog;
use Illuminate\Database\Seeder;

class TransportCarryoverChangelogSeeder extends Seeder
{
    public function run(): void
    {
        Changelog::updateOrCreate(['version' => 'transport-expense-carryover-1'], [
            'title' => '交通費申請に前月の未申請分を追加できます',
            'released_at' => '2026-12-10',
            'summary' => '月末までに申請できなかった前月分は、翌月分の申請に実際の発生日で追加できます。申請画面に入力できる日付の範囲を表示します。',
            'design_files' => ['z_instructions/archived/TRAINS_CARRYOVER_PLAN1.md'],
            'body' => '<section class="cl-feature"><ul><li>12月分の申請には、11月1日から12月31日までの発生日を入力できます。</li><li>11月分が受理済みの場合も、11月の未申請分は12月分へ追加できます。</li></ul></section>',
        ]);
    }
}
