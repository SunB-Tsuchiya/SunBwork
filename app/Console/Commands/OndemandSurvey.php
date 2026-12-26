<?php

namespace App\Console\Commands;

use App\Services\Ondemand\WorkbookSurvey;
use App\Services\SalesAnalysis\Exceptions\SalesWorkbookException;
use App\Services\SalesAnalysis\SalesWorkbookReader;
use Illuminate\Console\Command;

/**
 * オンデマンドの作業明細（xlsx）の構造を調べる。DB には書き込まない。
 * 実データの値（得意先名・品名・金額・ファイル名など）は表示しない。
 */
class OndemandSurvey extends Command
{
    protected $signature = 'ondemand:survey {files* : 作業明細の xlsx}';

    protected $description = 'オンデマンドの作業明細の件数と比率を表示する（値は表示しない）';

    public function handle(SalesWorkbookReader $reader, WorkbookSurvey $survey): int
    {
        ini_set('memory_limit', '1024M');

        $rows = [];
        $failed = 0;
        foreach (array_values($this->argument('files')) as $i => $path) {
            $number = $i + 1;
            try {
                $book = $reader->read($path);
            } catch (SalesWorkbookException $e) {
                $this->error("ファイル{$number}: ".$e->getMessage());
                $failed++;

                continue;
            }

            $this->line(sprintf(
                'ファイル%d: %s年 / 部署がオンデマンド: %s / 見出しの違う列: %s / %d行',
                $number,
                $book['title_year'] ?? '不明',
                str_contains((string) $book['department_label'], 'オンデマンド') ? 'はい' : 'いいえ',
                implode(',', array_column($book['header_mismatches'], 'column')) ?: 'なし',
                count($book['rows'])
            ));

            // 受注No はファイルをまたいで同じ番号があり得るので、そのまま連結する
            foreach ($book['rows'] as $row) {
                $rows[] = $row;
            }
        }

        if ($rows === []) {
            return self::FAILURE;
        }

        foreach ($survey->survey($rows) as $title => $items) {
            $this->newLine();
            $this->info("■ {$title}");
            foreach ($items as $label => $value) {
                $this->line("  {$label}: {$value}");
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
