<?php

namespace App\Console\Commands;

use App\Services\SalesAnalysis\SalesWorkbookReader;
use Illuminate\Console\Command;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * 「単価と台数があるのに金額が0円」の行の例を、担当者が確認するための xlsx に書き出す。
 * 出力ファイルには実データが入る。画面には件数だけを出す。
 */
class OndemandZeroSamples extends Command
{
    protected $signature = 'ondemand:zero-samples {output : 出力する xlsx} {files* : 作業明細の xlsx}';

    protected $description = 'オンデマンドの0円の行の例を xlsx に書き出す';

    private const PER_CATEGORY = 3;

    private const MAX_LINES_PER_ORDER = 12;

    private const COLUMNS = [
        'order_number' => '受注No', 'client_name' => '得意先名', 'product_name' => '品名', 'part_name' => '部品名',
        'category' => '分類', 'item_name' => '項目', 'progress' => '進行', 'remarks' => '備考',
        'format_size' => '判型', 'color_count' => '色数', 'quantity' => '台数', 'unit_price' => '単価',
        'line_amount' => '金額', 'order_amount_component' => '受注金額', 'plate_date' => 'SB下版日',
    ];

    public function handle(SalesWorkbookReader $reader): int
    {
        ini_set('memory_limit', '1024M');

        $picked = [];
        $perCategory = [];

        // 後ろのファイル（新しい年）から選ぶ
        foreach (array_reverse(array_values($this->argument('files'))) as $path) {
            $orders = [];
            foreach ($reader->read($path)['rows'] as $row) {
                $orders[(string) $row['order_number']][] = $row;
            }

            foreach ($orders as $lines) {
                if (count($lines) > self::MAX_LINES_PER_ORDER) {
                    continue;
                }
                foreach ($lines as $row) {
                    $category = (string) $row['category'];
                    if ($this->isPricedZero($row) && ($perCategory[$category] ?? 0) < self::PER_CATEGORY) {
                        $perCategory[$category] = ($perCategory[$category] ?? 0) + 1;
                        $picked[] = $lines;

                        break;
                    }
                }
            }
        }

        $this->write($this->argument('output'), $picked);
        $this->line('書き出した受注: '.count($picked).'件 / 行数: '.array_sum(array_map('count', $picked)));

        return self::SUCCESS;
    }

    private function isPricedZero(array $row): bool
    {
        return $row['line_amount'] !== null && (float) $row['line_amount'] === 0.0
            && (float) $row['unit_price'] !== 0.0 && (float) $row['quantity'] !== 0.0;
    }

    private function write(string $path, array $orders): void
    {
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet();
        $sheet->setTitle('0円の行の例');
        $sheet->fromArray(array_merge(['例の番号', '0円の行'], array_values(self::COLUMNS)));
        $sheet->getStyle('A1:Q1')->getFont()->setBold(true);
        $sheet->freezePane('A2');

        $line = 2;
        foreach ($orders as $i => $rows) {
            foreach ($rows as $row) {
                $zero = $this->isPricedZero($row);
                $values = [$i + 1, $zero ? '★' : ''];
                foreach (array_keys(self::COLUMNS) as $key) {
                    $values[] = $row[$key];
                }
                foreach ($values as $col => $value) {
                    if ($value === null || $value === '') {
                        continue;
                    }
                    // 文字列は式として扱わせない
                    $type = is_string($value) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC;
                    $sheet->setCellValueExplicit([$col + 1, $line], $value, $type);
                }
                if ($zero) {
                    $sheet->getStyle("A{$line}:Q{$line}")->getFill()->setFillType(Fill::FILL_SOLID)
                        ->getStartColor()->setRGB('FFF2A8');
                }
                $line++;
            }
            // 受注の区切りに1行あける
            $line++;
        }

        foreach (range('A', 'Q') as $column) {
            $sheet->getColumnDimension($column)->setWidth(in_array($column, ['D', 'E', 'F', 'J'], true) ? 24 : 11);
        }

        (new Xlsx($book))->save($path);
    }
}
