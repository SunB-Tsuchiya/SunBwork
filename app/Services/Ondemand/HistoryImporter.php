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
    public function replace(int $companyId, array $books, bool $keepOtherYears = false): OndemandImport
    {
        return DB::connection((new OndemandImport)->getConnectionName())->transaction(function () use ($companyId, $books, $keepOtherYears) {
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

            if ($keepOtherYears && $previousId) {
                $this->copyYears($previousId, $import, array_keys($books));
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

    /** 今回のファイルにない年は、前の取り込みから写す(精算から足した行は、あとで足し直す) */
    private function copyYears(int $previousId, OndemandImport $import, array $years): void
    {
        $columns = ['company_id', 'source_year', 'source_row_number', 'color_count', 'quantity', 'unit_price', 'line_amount',
            'order_amount', 'plate_date', ...self::TEXT_COLUMNS];
        $from = OndemandHistoryLine::query()->toBase()->where('import_id', $previousId)->whereNull('settlement_id')
            ->whereNotIn('source_year', $years)->select($columns)->selectRaw('? as import_id', [$import->id]);
        OndemandHistoryLine::query()->toBase()->insertUsing([...$columns, 'import_id'], $from);

        $all = OndemandHistoryLine::query()->toBase()->where('import_id', $import->id);
        $import->update([
            'year_from' => (int) (clone $all)->min('source_year'),
            'year_to' => (int) (clone $all)->max('source_year'),
            'line_count' => $all->count(),
        ]);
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
