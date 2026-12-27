<?php

namespace App\Services\Ondemand;

use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandImport;
use App\Services\SalesAnalysis\Exceptions\SalesWorkbookException;
use App\Services\SalesAnalysis\SalesOrderChannels;
use App\Services\SalesAnalysis\SalesWorkbookReader;
use Illuminate\Support\Facades\DB;

/** オンデマンドの作業明細を読み、会社の過去明細を一括で入れ替える */
class HistoryImporter
{
    /** 画面で取り込むファイル名の決まり(売上分析と同じ形) */
    public const NAME_EXAMPLES = ['オンデマンド_2026年.xlsx', 'オンデマンド_2026年08月.xlsx', 'オンデマンド_2026年04-09月.xlsx'];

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

    /**
     * ファイル名から期間を読む。決まりと違えば null。
     *
     * @return array{year: int, from: int, to: int}|null
     */
    public function period(string $name): ?array
    {
        // 全角の数字や半角カナで付けても読めるようにする
        $parsed = SalesOrderChannels::parseFilename(mb_convert_kana($name, 'KVas'), ['オンデマンド']);
        if (! $parsed || $parsed['order_channel'] !== SalesOrderChannels::STANDARD) {
            return null;
        }

        return [
            'year' => $parsed['source_year'],
            'from' => $parsed['source_month'] ?? 1,
            'to' => $parsed['source_month_end'] ?? $parsed['source_month'] ?? 12,
        ];
    }

    /**
     * 画面からの取り込み。ファイル名の期間と中身が合うかを全部確かめる。1つでも違えば何も取り込まない。
     *
     * @param  array<int, array{path: string, name: string}>  $files
     * @return array<int, array{name: string, year: int, from: int, to: int, rows: array}> 期間の順
     */
    public function readPeriods(array $files): array
    {
        $list = [];
        $bad = [];
        foreach ($files as $file) {
            $period = $this->period($file['name']);
            if ($period === null) {
                $bad[] = $file['name'];

                continue;
            }
            $list[] = $file + $period;
        }
        if ($bad) {
            throw new SalesWorkbookException('ファイル名が決まりと違います: '.implode('、', $bad)."\n例: ".implode(' / ', self::NAME_EXAMPLES));
        }
        usort($list, fn ($a, $b) => [$a['year'], $a['from']] <=> [$b['year'], $b['from']]);
        foreach ($list as $i => $file) {
            $previous = $list[$i - 1] ?? null;
            if ($previous && $previous['year'] === $file['year'] && $file['from'] <= $previous['to']) {
                throw new SalesWorkbookException("期間が重なっています: {$previous['name']} と {$file['name']}");
            }
        }

        foreach ($list as $i => $file) {
            $name = $file['name'];
            $book = $this->reader->read($file['path']);
            if ($book['header_mismatches'] !== []) {
                throw new SalesWorkbookException("{$name}: 見出しの違う列があります。");
            }
            if (! str_contains((string) $book['department_label'], 'オンデマンド')) {
                throw new SalesWorkbookException("{$name}: タイトルの部署がオンデマンドではありません。");
            }
            if ($book['title_year'] !== $file['year']) {
                throw new SalesWorkbookException("{$name}: ファイル名の年と、中のタイトルの年が違います。");
            }
            $outside = count(array_filter($book['rows'], fn ($row) => ! $this->inPeriod($row['plate_date'], $file)));
            if ($outside) {
                throw new SalesWorkbookException("{$name}: SB下版日がファイル名の期間の外にある行が {$outside}行あります。ファイル名の期間を確認してください。");
            }
            unset($list[$i]['path']);
            $list[$i]['rows'] = $book['rows'];
        }

        return $list;
    }

    /** 下版日のない行は、1年分のファイルだけで受け付ける */
    private function inPeriod(mixed $date, array $period): bool
    {
        if (! $date) {
            return $period['from'] === 1 && $period['to'] === 12;
        }
        $date = substr((string) ($date instanceof \DateTimeInterface ? $date->format('Y-m-d') : $date), 0, 10);
        [$year, $month] = [(int) substr($date, 0, 4), (int) substr($date, 5, 2)];

        return $year === $period['year'] && $month >= $period['from'] && $month <= $period['to'];
    }

    /** @param  array<int, array<int, array<string, mixed>>>  $books  read() の戻り値 */
    public function replace(int $companyId, array $books, ?array $periods = null): OndemandImport
    {
        return DB::connection((new OndemandImport)->getConnectionName())->transaction(function () use ($companyId, $books, $periods) {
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

            if ($periods !== null && $previousId) {
                $orders = collect($books)->flatten(1)->pluck('order_number')->filter()->unique()->values()->all();
                $this->keepOthers($previousId, $import, $periods, $orders);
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

    /**
     * 今回の期間の外にある行は、前の取り込みから写す(精算から足した行は、あとで足し直す)。
     * 下版日が別の月に移った受注が二重にならないよう、今回のファイルにある受注番号の行は写さない。
     */
    private function keepOthers(int $previousId, OndemandImport $import, array $periods, array $orders): void
    {
        $columns = ['company_id', 'source_year', 'source_row_number', 'color_count', 'quantity', 'unit_price', 'line_amount',
            'order_amount', 'plate_date', ...self::TEXT_COLUMNS];
        $from = OndemandHistoryLine::query()->toBase()->where('import_id', $previousId)->whereNull('settlement_id')
            ->select($columns)->selectRaw('? as import_id', [$import->id]);
        foreach ($periods as $p) {
            $from->where(function ($query) use ($p) {
                $query->where('source_year', '!=', $p['year']);
                if ($p['from'] > 1 || $p['to'] < 12) {
                    $start = sprintf('%04d-%02d-01', $p['year'], $p['from']);
                    $end = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $p['year'], $p['to'])));
                    $query->orWhereNull('plate_date')->orWhere('plate_date', '<', $start)->orWhere('plate_date', '>', $end);
                }
            });
        }
        foreach (array_chunk($orders, 1000) as $chunk) {
            $from->where(fn ($query) => $query->whereNull('order_number')->orWhereNotIn('order_number', $chunk));
        }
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
