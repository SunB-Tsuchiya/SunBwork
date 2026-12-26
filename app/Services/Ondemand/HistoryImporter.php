<?php

namespace App\Services\Ondemand;

use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandImport;
use App\Services\SalesAnalysis\Exceptions\SalesWorkbookException;
use App\Services\SalesAnalysis\SalesWorkbookReader;
use Illuminate\Support\Facades\DB;

/** オンデマンドの作業明細を読み、会社の過去明細を一括で入れ替える */
class HistoryImporter
{
    private const TEXT_COLUMNS = [
        'order_number', 'client_name', 'product_name', 'part_name', 'category',
        'item_name', 'progress', 'remarks', 'format_size',
    ];

    public function __construct(private SalesWorkbookReader $reader) {}

    /**
     * 全ファイルを読んで検査する。1つでも問題があれば例外にして、何も取り込まない。
     *
     * @param  array<int, string>  $paths
     * @return array<int, array<int, array<string, mixed>>> 年 => 行
     */
    public function read(array $paths): array
    {
        $books = [];
        foreach (array_values($paths) as $i => $path) {
            $label = 'ファイル'.($i + 1);
            $book = $this->reader->read($path);

            if ($book['header_mismatches'] !== []) {
                throw new SalesWorkbookException("{$label}: 見出しの違う列があります。");
            }
            if (! str_contains((string) $book['department_label'], 'オンデマンド')) {
                throw new SalesWorkbookException("{$label}: タイトルの部署がオンデマンドではありません。");
            }
            $year = $book['title_year'];
            if ($year === null || isset($books[$year])) {
                throw new SalesWorkbookException("{$label}: タイトルの年が読めないか、別のファイルと重複しています。");
            }
            $books[$year] = $book['rows'];
        }
        ksort($books);

        return $books;
    }

    /** @param  array<int, array<int, array<string, mixed>>>  $books  read() の戻り値 */
    public function replace(int $companyId, array $books): OndemandImport
    {
        return DB::connection((new OndemandImport)->getConnectionName())->transaction(function () use ($companyId, $books) {
            $previousId = OndemandImport::where('company_id', $companyId)->where('is_active', true)->value('id');

            $import = OndemandImport::create([
                'company_id' => $companyId,
                'year_from' => min(array_keys($books)),
                'year_to' => max(array_keys($books)),
                'file_count' => count($books),
                'line_count' => array_sum(array_map('count', $books)),
                'is_active' => false,
            ]);

            foreach ($books as $year => $rows) {
                foreach (array_chunk($rows, 500) as $chunk) {
                    OndemandHistoryLine::insert(array_map(
                        fn ($row) => $this->toRecord($row, $import->id, $companyId, $year),
                        $chunk
                    ));
                }
            }

            OndemandImport::where('company_id', $companyId)->where('is_active', true)->update(['is_active' => false]);
            $import->update(['is_active' => true]);

            // 今回と直前の取り込みだけを残す（明細は外部キーで一緒に消える）
            OndemandImport::where('company_id', $companyId)
                ->whereNotIn('id', array_filter([$import->id, $previousId]))
                ->delete();

            return $import;
        });
    }

    private function toRecord(array $row, int $importId, int $companyId, int $year): array
    {
        $record = [
            'import_id' => $importId,
            'company_id' => $companyId,
            'source_year' => $year,
            'source_row_number' => $row['source_row_number'],
            'color_count' => $row['color_count'],
            'quantity' => $row['quantity'],
            'unit_price' => $row['unit_price'],
            'line_amount' => $row['line_amount'],
            'order_amount' => $row['order_amount_component'],
            'plate_date' => $row['plate_date'],
        ];
        foreach (self::TEXT_COLUMNS as $key) {
            $record[$key] = $row[$key];
        }

        return $record;
    }
}
