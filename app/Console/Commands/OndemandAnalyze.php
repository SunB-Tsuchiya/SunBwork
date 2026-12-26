<?php

namespace App\Console\Commands;

use App\Models\Ondemand\OndemandHistoryLine;
use App\Services\Ondemand\SeriesAnalysis;
use App\Services\Ondemand\SeriesKey;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * 得意先と案件の繰り返しの傾向。画面には件数と比率だけを出す。
 * --excel を付けると、担当者が確認するための実名入りの一覧を書き出す。
 */
class OndemandAnalyze extends Command
{
    protected $signature = 'ondemand:analyze {--company= : 会社ID} {--excel= : 実名入りの一覧の出力先}';

    protected $description = 'オンデマンドの案件の傾向を調べる';

    private const LIST_SERIES = 200;

    public function handle(SeriesAnalysis $analysis): int
    {
        ini_set('memory_limit', '1024M');

        $lines = OndemandHistoryLine::query()->active((int) $this->option('company'))
            ->toBase()->orderBy('id')->cursor()->map(fn ($row) => (array) $row);
        $orders = $analysis->orders($lines);
        if ($orders === []) {
            $this->error('明細がありません。');

            return self::FAILURE;
        }

        foreach ($analysis->analyze($orders) as $title => $items) {
            $this->newLine();
            $this->info("■ {$title}");
            foreach ($items as $label => $value) {
                $this->line("  {$label}: {$value}");
            }
        }

        if ($path = $this->option('excel')) {
            $this->export($path, $orders);
            $this->newLine();
            $this->line('一覧を書き出しました。');
        }

        return self::SUCCESS;
    }

    private function export(string $path, array $orders): void
    {
        $series = [];
        foreach ($orders as $o) {
            $series[$o['client'].'|'.SeriesKey::product($o['product'], 'case')][] = $o;
        }
        $series = array_filter($series, fn ($s) => count($s) > 1);
        uasort($series, fn ($a, $b) => array_sum(array_column($b, 'total')) <=> array_sum(array_column($a, 'total')));
        $series = array_values(array_slice($series, 0, self::LIST_SERIES));

        $years = array_values(array_unique(array_map(fn ($o) => substr($o['date'], 0, 4), $orders)));
        sort($years);

        $head = ['案件番号', '得意先名', '品名（直近）', '回数'];
        foreach ($years as $y) {
            $head[] = "{$y}年 回数";
            $head[] = "{$y}年 金額";
        }
        $summary = [$head];
        $detail = [['案件番号', '下版日', '時期', '品名', '受注の金額', '前回比', '作業の種類数']];

        foreach ($series as $i => $list) {
            $last = end($list);
            $row = [$i + 1, $last['client_name'], $last['product'], count($list)];
            foreach ($years as $y) {
                $own = array_filter($list, fn ($o) => str_starts_with($o['date'], $y));
                $row[] = count($own) ?: null;
                $row[] = $own ? array_sum(array_column($own, 'total')) : null;
            }
            $summary[] = $row;

            $previous = null;
            foreach ($list as $o) {
                $detail[] = [$i + 1, $o['date'], SeriesKey::slot($o['product']) ?: null, $o['product'], $o['total'], $previous ? round($o['total'] / $previous, 2) : null, count($o['items'])];
                $previous = $o['total'];
            }
        }

        $book = new Spreadsheet;
        foreach (['案件の一覧' => $summary, '回ごとの明細' => $detail] as $title => $rows) {
            $sheet = $title === '案件の一覧' ? $book->getActiveSheet() : $book->createSheet();
            $sheet->setTitle($title);
            foreach ($rows as $r => $row) {
                foreach ($row as $c => $value) {
                    if ($value === null) {
                        continue;
                    }
                    // 文字列は式として扱わせない
                    $sheet->setCellValueExplicit([$c + 1, $r + 1], $value, is_string($value) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
                }
            }
            $sheet->freezePane('A2');
            $sheet->getStyle('1:1')->getFont()->setBold(true);
        }
        $book->getSheet(0)->getColumnDimension('B')->setWidth(28);
        $book->getSheet(0)->getColumnDimension('C')->setWidth(50);
        $book->getSheet(1)->getColumnDimension('D')->setWidth(50);
        $book->setActiveSheetIndex(0);

        (new Xlsx($book))->save($path);
    }
}
