<?php

namespace App\Console\Commands\MGinbon;

use App\Services\MGinbon\MGinbonTestEdition;
use Illuminate\Console\Command;
use RuntimeException;

class MGinbonCreateTestEdition extends Command
{
    protected $signature = 'mginbon:create-test-edition {year : 複製元の年度}';

    protected $description = '銀本の通常版から編集用テスト版を一度だけ作成する';

    public function handle(MGinbonTestEdition $edition): int
    {
        $year = filter_var($this->argument('year'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => 2100]]);
        if ($year === false) {
            $this->error('2000〜2100の年度を指定してください。');

            return self::FAILURE;
        }

        try {
            $result = $edition->create($year);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($result['created'] ? 'テスト版を作成しました。' : '既存のテスト版を使用します。');
        $this->line("年度 {$year} / プロジェクトID {$result['id']} / 媒体 {$result['items']}件");

        return self::SUCCESS;
    }
}
