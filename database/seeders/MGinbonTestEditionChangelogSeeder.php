<?php

namespace Database\Seeders;

use App\Models\Changelog;
use Illuminate\Database\Seeder;

class MGinbonTestEditionChangelogSeeder extends Seeder
{
    public function run(): void
    {
        Changelog::updateOrCreate(['version' => 'mginbon-test-edition-2026'], [
            'title' => '銀本進行に2026年テスト版を追加',
            'released_at' => '2026-12-04',
            'summary' => '2026年のデータを基に、編集・検索・一括登録・帳票出力を試せるテスト版を追加しました。',
            'design_files' => ['z_instructions/MGINBON_TRIAL_PLAN1.md'],
            'body' => '<section class="cl-feature"><h3>2026年テスト版</h3><ul><li>Coordinatorの銀本進行から「2026年 テスト版を開く」を選びます。</li><li>テスト版の保存内容は複製したデータにだけ反映されます。</li><li>テスト版の仮担当は銀本画面内に記録されます。</li></ul></section>',
        ]);
    }
}
