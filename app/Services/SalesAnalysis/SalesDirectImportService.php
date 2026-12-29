<?php

namespace App\Services\SalesAnalysis;

use App\Models\Sales\SalesActiveMonth;
use App\Models\Sales\SalesAuditLog;
use App\Models\Sales\SalesDirectFile;
use App\Models\Sales\SalesDirectLine;
use App\Models\Sales\SalesDirectOrder;
use App\Models\Sales\SalesImport;
use App\Models\Sales\SalesOrder;
use App\Models\Sales\SalesOrderDetail;
use App\Models\User;
use App\Services\SalesAnalysis\Exceptions\SalesImportConfirmException;
use App\Services\SalesAnalysis\Exceptions\SalesWorkbookException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * サン・ブレーンの独自受注の取込（SBDIRECT_PLAN1.md）。
 *
 * A（作業明細。`企画_2026年_独自.xlsx`）と B（受注の一覧。`SB独自_2026.xlsx`）を元データとして保存し、
 * 受注番号でつないで sales_orders（order_channel=direct）を作る。
 *  - 金額＝B の受注額、月＝B の出荷日、部署と作業内訳＝A（部署の決め方は SalesDirectAllocator）
 *  - A か B を差し替えると、関係する年だけを作り直す（版を上げ、有効な月を付け替える）
 *  - A にあって B にない受注は、金額も月も決まらないので作らない（B を取り込めば自動でつながる）
 * 経由（order_channel=standard）のデータには触らない。得意先名・品名・金額はログに出さない。
 */
class SalesDirectImportService
{
    /** 明細の金額と受注額の差を入れる行の名前（分類別・項目別の合計を、売上の合計とそろえるため） */
    public const NO_BREAKDOWN_LABEL = '（内訳なし）';

    private const PREVIEW_TTL_MINUTES = 30;

    private const LINE_FIELDS = [
        'client_name', 'product_name', 'part_name', 'category', 'item_name', 'progress', 'remarks', 'format_size',
        'color_count', 'quantity', 'unit_price', 'line_amount', 'order_amount_component',
    ];

    public function __construct(
        private SalesWorkbookReader $lineReader,
        private SalesDirectLedgerReader $ledgerReader,
        private SalesDirectAllocator $allocator,
        private SalesImportService $importService,
    ) {
    }

    /**
     * ファイル名から種類・部署・年を決める。規則外は null。A は年単位だけ（日付がなく、月を確かめられないため）。
     *
     * @return array{kind: string, department_key: ?string, year: int}|null
     */
    public function parseFilename(int $companyId, string $filename): ?array
    {
        if (preg_match('/^SB独自_(\d{4})年?\.xlsx$/u', $filename, $m)) {
            return ['kind' => SalesDirectFile::LEDGER, 'department_key' => null, 'year' => (int) $m[1]];
        }

        $parsed = SalesOrderChannels::parseFilename($filename, array_values(SalesDepartments::labelsFor($companyId)));
        if ($parsed === null || $parsed['order_channel'] !== SalesOrderChannels::DIRECT || $parsed['source_type'] !== 'annual') {
            return null;
        }

        return [
            'kind' => SalesDirectFile::LINES,
            'department_key' => SalesDepartments::keyFromLabel($companyId, $parsed['department_label']),
            'year' => $parsed['source_year'],
        ];
    }

    /**
     * 取込前の確認。DBには何も書かない。問題がなければ、確定に使うトークンを返す。
     *
     * @param  array<int, array{path: string, filename: string}>  $uploads
     */
    public function preview(int $companyId, int $userId, array $uploads): array
    {
        $errors = [];
        $files = [];
        foreach ($uploads as $upload) {
            [$file, $fileErrors] = $this->readFile($companyId, $upload['path'], $upload['filename']);
            $errors = array_merge($errors, array_map(fn ($e) => "{$upload['filename']}: {$e}", $fileErrors));
            if ($file === null) {
                continue;
            }
            $target = $this->targetKey($file);
            if (isset($files[$target])) {
                $errors[] = "{$upload['filename']}: 同じ対象のファイルが2つ選ばれています。";

                continue;
            }
            $files[$target] = $file;
        }

        $stateMarker = $this->stateMarker($companyId);
        $before = $this->loadState($companyId);
        $after = $before;
        foreach ($files as $file) {
            $after = $this->applyFile($after, $file);
        }
        $errors = array_merge($errors, $this->duplicateErrors($companyId, $files, $before));

        if ($errors !== []) {
            return ['valid' => false, 'errors' => array_values(array_unique($errors)), 'files' => [], 'years' => [], 'issues' => null, 'preview_token' => null];
        }

        $years = $this->affectedYears($before, $after, $files);
        $built = $this->buildOrders($after);

        $token = (string) Str::uuid();
        $this->importService->previewCacheStore()->put(
            $this->cacheKey($token),
            Crypt::encrypt(['company_id' => $companyId, 'user_id' => $userId, 'files' => array_values($files), 'state_marker' => $stateMarker]),
            now()->addMinutes(self::PREVIEW_TTL_MINUTES)
        );

        return [
            'valid' => true,
            'errors' => [],
            'files' => array_map(fn ($f) => $this->describeFile($companyId, $f), array_values($files)),
            'years' => array_map(fn ($y) => $this->yearSummary($companyId, $y, $built), $years),
            'issues' => $this->issues($companyId, $after, $built),
            'preview_token' => $token,
        ];
    }

    /**
     * 確認した内容を保存し、関係する年の受注を作り直す。
     *
     * @return array{years: array<int, int>, order_count: int}
     *
     * @throws SalesImportConfirmException
     */
    public function confirm(string $token, int $companyId, int $userId): array
    {
        $store = $this->importService->previewCacheStore();
        // 会社単位で1件ずつ。別の人の取込と重なると、片方のファイルを見ずに作り直してしまうため
        $lock = $store->lock("sales_direct_import_lock:{$companyId}", 300);
        if (! $lock->get()) {
            throw new SalesImportConfirmException('ほかの取込を処理中です。しばらくしてから再度お試しください。');
        }

        try {
            $encrypted = $store->get($this->cacheKey($token));
            if (! $encrypted) {
                throw new SalesImportConfirmException('確認の有効期限が切れました。もう一度ファイルを選んで確認してください。');
            }
            $data = Crypt::decrypt($encrypted);
            if ($data['user_id'] !== $userId || $data['company_id'] !== $companyId) {
                throw new SalesImportConfirmException('この確認結果は使えません。もう一度ファイルを選んで確認してください。');
            }
            if ($data['state_marker'] !== $this->stateMarker($companyId)) {
                throw new SalesImportConfirmException('確認のあとに別の取込がありました。もう一度ファイルを選んで確認してください。');
            }

            $files = $data['files'];
            $result = DB::connection('sales')->transaction(function () use ($files, $companyId, $userId) {
                $before = $this->loadState($companyId);
                foreach ($files as $file) {
                    $this->saveFile($companyId, $userId, $file);
                }
                $after = $this->loadState($companyId);
                $built = $this->buildOrders($after);
                $years = $this->affectedYears($before, $after, $files);
                $count = 0;
                foreach ($years as $year) {
                    $count += $this->rebuildYear($companyId, $userId, $year, $built[$year] ?? []);
                }

                return ['years' => $years, 'order_count' => $count];
            });

            $store->forget($this->cacheKey($token));
        } finally {
            $lock->release();
        }

        SalesAuditLog::create([
            'user_id' => $userId,
            'action' => 'import',
            'target_type' => 'sales_direct',
            'context' => ['file_count' => count($files), 'years' => $result['years'], 'order_count' => $result['order_count']],
        ]);

        return $result;
    }

    /** 今の登録状況（取込画面の一覧）。年ごとの、取り込んだファイルと、独自売上の合計 */
    public function status(int $companyId): array
    {
        $files = SalesDirectFile::where('company_id', $companyId)->where('is_current', true)->get();
        $keys = SalesDepartments::enabledKeysFor($companyId);

        return $files->pluck('source_year')->unique()->sortDesc()->values()->map(function (int $year) use ($files, $keys, $companyId) {
            $ofYear = $files->where('source_year', $year);
            $info = fn (?SalesDirectFile $f) => $f === null ? null : [
                'order_count' => $f->order_count, 'version' => $f->version, 'imported_at' => $f->imported_at?->toIso8601String(),
            ];

            return [
                'year' => $year,
                'ledger' => $info($ofYear->firstWhere('kind', SalesDirectFile::LEDGER)),
                'lines' => collect($keys)->mapWithKeys(fn ($k) => [
                    $k => $info($ofYear->first(fn ($f) => $f->kind === SalesDirectFile::LINES && $f->department_key === $k)),
                ])->all(),
            ] + $this->registeredTotals($companyId, $year);
        })->all();
    }

    /**
     * データ登録状況の「独自受注」タブ。年ごとに、B（受注の一覧）は月別、A（作業明細）は部署別の登録状況を返す
     * （A には日付がないので、月別には出せない）。登録のある最初の年から今年までを、抜けている年も含めて新しい順に並べる。
     */
    public function registrationStatus(int $companyId): array
    {
        $files = SalesDirectFile::where('company_id', $companyId)->orderByDesc('imported_at')->orderByDesc('id')->get();
        $current = $files->where('is_current', true);
        if ($current->isEmpty()) {
            return [];
        }

        $userNames = User::whereIn('id', $files->pluck('imported_by')->unique())->pluck('name', 'id');
        $months = SalesDirectOrder::where('company_id', $companyId)
            ->selectRaw('source_year, MONTH(shipped_on) as month, COUNT(*) as order_count, SUM(order_amount) as amount')
            ->groupBy('source_year', 'month')->get()->groupBy('source_year');
        // A か B の片方にしかない受注（年ごとの件数）
        $withoutLines = SalesDirectOrder::where('sales_direct_orders.company_id', $companyId)
            ->whereNotExists(fn ($q) => $q->from('sales_direct_lines as l')->whereColumn('l.company_id', 'sales_direct_orders.company_id')->whereColumn('l.order_number', 'sales_direct_orders.order_number'))
            ->selectRaw('source_year, COUNT(*) as c')->groupBy('source_year')->pluck('c', 'source_year');
        $withoutLedger = SalesDirectLine::where('sales_direct_lines.company_id', $companyId)
            ->whereNotExists(fn ($q) => $q->from('sales_direct_orders as o')->whereColumn('o.company_id', 'sales_direct_lines.company_id')->whereColumn('o.order_number', 'sales_direct_lines.order_number'))
            ->selectRaw('source_year, COUNT(DISTINCT order_number) as c')->groupBy('source_year')->pluck('c', 'source_year');

        $describe = fn (SalesDirectFile $f) => [
            'kind' => $f->kind,
            'department_label' => $f->department_key === null ? null : SalesDepartments::labelForKey($companyId, $f->department_key),
            'original_filename' => $f->original_filename,
            'order_count' => $f->order_count,
            'row_count' => $f->row_count,
            'version' => $f->version,
            'is_current' => $f->is_current,
            'imported_at' => $f->imported_at?->toIso8601String(),
            'imported_by' => $userNames->get($f->imported_by, '不明'),
        ];

        $thisYear = (int) now()->format('Y');
        $thisMonth = (int) now()->format('n');

        return collect(range($thisYear, (int) $current->min('source_year')))->map(function (int $year) use ($companyId, $files, $current, $months, $withoutLines, $withoutLedger, $describe, $thisYear, $thisMonth) {
            $ledger = $current->first(fn ($f) => $f->kind === SalesDirectFile::LEDGER && $f->source_year === $year);
            $ofYear = ($months[$year] ?? collect())->keyBy('month');
            $last = (int) $ofYear->keys()->max();

            return [
                'year' => $year,
                'ledger' => $ledger === null ? null : $describe($ledger),
                'months' => array_map(function (int $month) use ($year, $ledger, $ofYear, $last, $thisYear, $thisMonth) {
                    $row = $ofYear->get($month);

                    return [
                        'month' => $month,
                        // 最新の出荷月より後は、まだ一覧に入っていない月とみなす（0円とは区別する）
                        'state' => match (true) {
                            $row !== null => 'has_sales',
                            $year === $thisYear && $month > $thisMonth => 'future',
                            $ledger === null || $month > $last => 'no_data',
                            default => 'zero',
                        },
                        'order_count' => (int) ($row->order_count ?? 0),
                        'amount' => (float) ($row->amount ?? 0),
                    ];
                }, range(1, 12)),
                'lines' => array_map(function (string $key) use ($companyId, $current, $year, $describe) {
                    $file = $current->first(fn ($f) => $f->kind === SalesDirectFile::LINES && $f->source_year === $year && $f->department_key === $key);

                    return ['key' => $key, 'label' => SalesDepartments::labelForKey($companyId, $key), 'file' => $file === null ? null : $describe($file)];
                }, SalesDepartments::enabledKeysFor($companyId)),
                'without_lines_count' => (int) ($withoutLines[$year] ?? 0),
                'without_ledger_count' => (int) ($withoutLedger[$year] ?? 0),
                'files' => $files->where('source_year', $year)->map($describe)->values()->all(),
            ] + $this->registeredTotals($companyId, $year);
        })->all();
    }

    // ── ファイルの読み取りと検証 ─────────────────────────────────

    /** @return array{0: ?array, 1: array<int, string>} */
    private function readFile(int $companyId, string $path, string $filename): array
    {
        $parsed = $this->parseFilename($companyId, $filename);
        if ($parsed === null) {
            return [null, ['ファイル名が規則と一致しません（例: 企画_2026年_独自.xlsx ／ SB独自_2026.xlsx）。']];
        }
        if ($parsed['year'] < 2000 || $parsed['year'] > (int) now()->format('Y')) {
            return [null, ["対象年（{$parsed['year']}年）が正しくありません。"]];
        }

        try {
            [$rows, $errors] = $parsed['kind'] === SalesDirectFile::LEDGER
                ? $this->readLedger($path, $parsed['year'])
                : $this->readLines($path, $companyId, $parsed['department_key']);
        } catch (SalesWorkbookException $e) {
            return [null, [$e->getMessage()]];
        }

        return [$parsed + ['filename' => $filename, 'sha256' => hash_file('sha256', $path), 'rows' => $rows], $errors];
    }

    private function readLedger(string $path, int $year): array
    {
        ['rows' => $rows, 'errors' => $errors] = $this->ledgerReader->read($path);

        $seen = [];
        foreach ($rows as $row) {
            $number = $row['order_number'];
            if ($number === null) {
                continue;
            }
            if (isset($seen[$number])) {
                $errors[] = "受注No {$number} が2行以上あります。";
            }
            $seen[$number] = true;
            if ($row['shipped_on'] !== null && (int) substr($row['shipped_on'], 0, 4) !== $year) {
                $errors[] = "受注No {$number}: 出荷日（{$row['shipped_on']}）が対象年（{$year}年）ではありません。";
            }
        }

        return [$rows, $errors];
    }

    private function readLines(string $path, int $companyId, string $departmentKey): array
    {
        $workbook = $this->lineReader->read($path);

        $errors = array_map(
            fn ($m) => "見出し不一致: {$m['column']}列 期待値「{$m['expected']}」実際「{$m['actual']}」",
            $workbook['header_mismatches']
        );
        $expected = SalesDepartments::labelForKey($companyId, $departmentKey);
        if ($workbook['department_label'] !== null && $workbook['department_label'] !== $expected) {
            $errors[] = "ファイル名の部署（{$expected}）と、中の表題の部署（{$workbook['department_label']}）が違います。";
        }
        foreach ($workbook['rows'] as $row) {
            if ($row['order_number'] === null) {
                $errors[] = "{$row['source_row_number']}行目: 受注Noが空です。";
            }
        }

        $rows = array_map(
            fn ($r) => ['source_row_number' => $r['source_row_number'], 'order_number' => $r['order_number']] + array_intersect_key($r, array_flip(self::LINE_FIELDS)),
            $workbook['rows']
        );

        return [$rows, $errors];
    }

    /** 同じ受注Noが別の年のファイルにもある＝年の違うファイルを選んだ可能性が高いので止める */
    private function duplicateErrors(int $companyId, array $files, array $before): array
    {
        $state = $before;
        foreach ($files as $file) {
            $state = $this->removeTarget($state, $file);
        }

        $errors = [];
        foreach ($files as $file) {
            $dept = $file['department_key'];
            $hits = [];
            foreach (array_unique(array_filter(array_column($file['rows'], 'order_number'))) as $number) {
                $existing = $file['kind'] === SalesDirectFile::LEDGER
                    ? ($state['ledger'][$number]['source_year'] ?? null)
                    : ($state['lines'][$number][$dept][0]['source_year'] ?? null);
                if ($existing !== null) {
                    $hits[$existing][] = $number;
                }
            }
            foreach ($hits as $year => $numbers) {
                $sample = implode('、', array_slice($numbers, 0, 5)) . (count($numbers) > 5 ? ' ほか' : '');
                $errors[] = "{$file['filename']}: {$year}年のファイルと同じ受注Noが" . count($numbers) . "件あります（{$sample}）。年の違うファイルではないか確認してください。";
            }
            $state = $this->applyFile($state, $file);
        }

        return $errors;
    }

    // ── 状態（元データをメモリに載せたもの） ─────────────────────

    /** @return array{ledger: array<string, array>, lines: array<string, array<string, array<int, array>>>} */
    private function loadState(int $companyId): array
    {
        $state = ['ledger' => [], 'lines' => []];
        foreach (SalesDirectOrder::where('company_id', $companyId)->toBase()->get() as $row) {
            $row = (array) $row;
            $row['order_amount'] = (float) $row['order_amount'];
            $state['ledger'][$row['order_number']] = $row;
        }
        foreach (SalesDirectLine::where('company_id', $companyId)->orderBy('source_year')->orderBy('source_row_number')->toBase()->get() as $row) {
            $row = (array) $row;
            $state['lines'][$row['order_number']][$row['department_key']][] = $row;
        }

        return $state;
    }

    private function removeTarget(array $state, array $file): array
    {
        if ($file['kind'] === SalesDirectFile::LEDGER) {
            $state['ledger'] = array_filter($state['ledger'], fn ($r) => (int) $r['source_year'] !== $file['year']);

            return $state;
        }

        foreach ($state['lines'] as $number => $departments) {
            if (! isset($departments[$file['department_key']])) {
                continue;
            }
            $kept = array_values(array_filter($departments[$file['department_key']], fn ($r) => (int) $r['source_year'] !== $file['year']));
            if ($kept !== []) {
                $state['lines'][$number][$file['department_key']] = $kept;
            } else {
                unset($state['lines'][$number][$file['department_key']]);
                if ($state['lines'][$number] === []) {
                    unset($state['lines'][$number]);
                }
            }
        }

        return $state;
    }

    private function applyFile(array $state, array $file): array
    {
        $state = $this->removeTarget($state, $file);
        foreach ($file['rows'] as $row) {
            if ($row['order_number'] === null) {
                continue;
            }
            $row['source_year'] = $file['year'];
            if ($file['kind'] === SalesDirectFile::LEDGER) {
                $state['ledger'][$row['order_number']] = $row;
            } else {
                $state['lines'][$row['order_number']][$file['department_key']][] = $row;
            }
        }

        return $state;
    }

    /** @return array<int, int> 作り直す年（B の年＝出荷日の年）。昇順 */
    private function affectedYears(array $before, array $after, array $files): array
    {
        $years = [];
        foreach ($files as $file) {
            if ($file['kind'] === SalesDirectFile::LEDGER) {
                $years[$file['year']] = true;

                continue;
            }
            // A を差し替えたら、差し替え前後の受注が属する年（A の年と違うことがある）
            foreach ([$before, $after] as $state) {
                foreach ($state['lines'] as $number => $departments) {
                    $isOfFile = collect($departments[$file['department_key']] ?? [])->contains(fn ($r) => (int) $r['source_year'] === $file['year']);
                    if ($isOfFile && isset($after['ledger'][$number])) {
                        $years[(int) $after['ledger'][$number]['source_year']] = true;
                    }
                }
            }
        }
        $years = array_keys($years);
        sort($years);

        return $years;
    }

    // ── 結合 ─────────────────────────────────────────────

    /**
     * B の1行ごとに A をつなぎ、部署に割り当てた受注を作る。
     *
     * @return array<int, array<string, array<int, array>>> 年 => 部署キー => 受注
     */
    private function buildOrders(array $state): array
    {
        $built = [];
        foreach ($state['ledger'] as $number => $ledger) {
            $departments = $state['lines'][$number] ?? [];
            $amounts = array_map(fn ($rows) => (float) array_sum(array_map(fn ($r) => (float) ($r['order_amount_component'] ?? 0), $rows)), $departments);

            // 得意先名・品名は A を使う（経由と同じ帳票の出力なので、得意先の合算がそろう）
            $first = $departments === [] ? null : reset($departments)[0];

            foreach ($this->allocator->allocate($ledger['order_amount'], $amounts) as $key => $amount) {
                $details = $key === SalesDepartments::UNASSIGNED ? array_merge(...array_values($departments ?: [[]])) : $departments[$key];
                $gap = $amount - array_sum(array_map(fn ($r) => (float) ($r['line_amount'] ?? 0), $details));

                $built[(int) $ledger['source_year']][$key][] = [
                    'order_number' => (string) $number,
                    'client_name' => $first['client_name'] ?? $ledger['client_name'],
                    'product_name' => $first['product_name'] ?? $ledger['product_name'],
                    'shipped_on' => $ledger['shipped_on'],
                    'amount' => $amount,
                    'gap' => $gap,
                    'details' => $details,
                ];
            }
        }

        return $built;
    }

    private function yearSummary(int $companyId, int $year, array $built): array
    {
        $byDepartment = $built[$year] ?? [];
        $numbers = [];
        $total = 0.0;
        $departments = [];
        foreach ([...SalesDepartments::enabledKeysFor($companyId), SalesDepartments::UNASSIGNED] as $key) {
            $orders = $byDepartment[$key] ?? [];
            $amount = array_sum(array_column($orders, 'amount'));
            $total += $amount;
            $numbers += array_flip(array_column($orders, 'order_number'));
            $departments[] = ['key' => $key, 'label' => SalesDepartments::labelForKey($companyId, $key), 'order_count' => count($orders), 'amount' => (float) $amount];
        }

        return ['year' => $year, 'order_count' => count($numbers), 'total_amount' => (float) $total, 'departments' => $departments]
            + ['existing' => $this->registeredTotals($companyId, $year)];
    }

    /** 確認が必要な受注。止めずに一覧で見せる */
    private function issues(int $companyId, array $state, array $built): array
    {
        $label = fn ($key) => SalesDepartments::labelForKey($companyId, $key);
        $numbersOf = fn (array $departments) => array_map($label, array_map('strval', array_keys($departments)));

        $missing = $ledgerOnly = $zero = $mismatch = $unassigned = [];
        foreach ($state['lines'] as $number => $departments) {
            $year = (int) reset($departments)[0]['source_year'];
            if (! isset($state['ledger'][$number])) {
                $missing[] = ['order_number' => (string) $number, 'year' => $year, 'departments' => $numbersOf($departments)];
            } elseif ((int) $state['ledger'][$number]['source_year'] !== $year) {
                $mismatch[] = ['order_number' => (string) $number, 'year' => (int) $state['ledger'][$number]['source_year'], 'lines_year' => $year, 'departments' => $numbersOf($departments)];
            }
        }
        foreach ($state['ledger'] as $number => $row) {
            $departments = $state['lines'][$number] ?? [];
            $item = ['order_number' => (string) $number, 'year' => (int) $row['source_year'], 'amount' => $row['order_amount'], 'departments' => $numbersOf($departments)];
            if ($departments === []) {
                $ledgerOnly[] = $item;
            }
            if (abs($row['order_amount']) < 0.001) {
                $zero[] = $item;
            }
        }
        foreach ($built as $year => $byDepartment) {
            foreach ($byDepartment[SalesDepartments::UNASSIGNED] ?? [] as $order) {
                $departments = $state['lines'][$order['order_number']] ?? [];
                if ($departments !== []) {
                    $unassigned[] = ['order_number' => $order['order_number'], 'year' => $year, 'amount' => $order['amount'], 'departments' => $numbersOf($departments)];
                }
            }
        }

        return [
            'missing_in_ledger' => $missing,
            'ledger_only' => $ledgerOnly,
            'zero_amount' => $zero,
            'year_mismatch' => $mismatch,
            'unassigned' => $unassigned,
        ];
    }

    // ── 保存 ─────────────────────────────────────────────

    private function saveFile(int $companyId, int $userId, array $file): void
    {
        $target = ['company_id' => $companyId, 'kind' => $file['kind'], 'department_key' => $file['department_key'], 'source_year' => $file['year']];
        $previous = SalesDirectFile::where($target)->get();
        foreach ([SalesDirectOrder::class, SalesDirectLine::class] as $model) {
            $model::whereIn('sales_direct_file_id', $previous->pluck('id'))->delete();
        }
        SalesDirectFile::whereIn('id', $previous->pluck('id'))->update(['is_current' => false]);

        $record = SalesDirectFile::create($target + [
            'version' => (int) $previous->max('version') + 1,
            'is_current' => true,
            'original_filename' => $file['filename'],
            'file_sha256' => $file['sha256'],
            'row_count' => count($file['rows']),
            'order_count' => count(array_unique(array_column($file['rows'], 'order_number'))),
            'imported_by' => $userId,
            'imported_at' => now(),
        ]);

        $common = ['sales_direct_file_id' => $record->id, 'company_id' => $companyId, 'source_year' => $file['year'], 'created_at' => now(), 'updated_at' => now()];
        $isLedger = $file['kind'] === SalesDirectFile::LEDGER;
        if (! $isLedger) {
            $common['department_key'] = $file['department_key'];
        }
        foreach (array_chunk($file['rows'], 500) as $chunk) {
            ($isLedger ? SalesDirectOrder::class : SalesDirectLine::class)::insert(array_map(fn ($r) => $r + $common, $chunk));
        }
    }

    /**
     * 1年分の独自の受注を作り直す。古い版は残し、有効な月だけを新しい版に付け替える（経由の取込と同じ考え方）。
     *
     * @param  array<string, array<int, array>>  $byDepartment
     */
    private function rebuildYear(int $companyId, int $userId, int $year, array $byDepartment): int
    {
        SalesActiveMonth::where('company_id', $companyId)->where('order_channel', SalesOrderChannels::DIRECT)->where('sales_year', $year)->delete();

        $lastMonth = $this->lastRegisteredMonth($year, $byDepartment);
        if ($lastMonth < 1) {
            return 0;
        }

        $keys = SalesDepartments::enabledKeysFor($companyId);
        if (! empty($byDepartment[SalesDepartments::UNASSIGNED])) {
            $keys[] = SalesDepartments::UNASSIGNED;
        }

        $numbers = [];
        foreach ($keys as $key) {
            $orders = $byDepartment[$key] ?? [];
            $numbers += array_flip(array_column($orders, 'order_number'));
            $import = $this->createImport($companyId, $userId, $year, $lastMonth, $key, $orders);
            $this->insertOrders($import, $orders);

            // updateOrCreate ではなく作り直す（「複数回取込あり」の印は、登録日時と更新日時の差で付くため）
            SalesActiveMonth::insert(array_map(fn ($month) => [
                'company_id' => $companyId, 'department_key' => $key, 'order_channel' => SalesOrderChannels::DIRECT,
                'sales_year' => $year, 'sales_month' => $month, 'sales_import_id' => $import->id,
                'activated_by' => $userId, 'activated_at' => now(), 'created_at' => $now = now(), 'updated_at' => $now,
            ], range(1, $lastMonth)));
        }

        return count($numbers);
    }

    /** 登録済みとする最後の月＝その年の最新の出荷月（今年は今月まで）。先の月を「登録済み・0円」にしない */
    private function lastRegisteredMonth(int $year, array $byDepartment): int
    {
        $last = 0;
        foreach ($byDepartment as $orders) {
            foreach ($orders as $order) {
                $last = max($last, (int) substr($order['shipped_on'], 5, 2));
            }
        }

        return $year === (int) now()->format('Y') ? min($last, (int) now()->format('n')) : $last;
    }

    private function createImport(int $companyId, int $userId, int $year, int $lastMonth, string $key, array $orders): SalesImport
    {
        $version = (int) SalesImport::where('company_id', $companyId)->where('department_key', $key)
            ->where('order_channel', SalesOrderChannels::DIRECT)->where('source_year', $year)->max('version') + 1;
        $isFullYear = $lastMonth === 12;

        return SalesImport::create([
            'company_id' => $companyId,
            'department_key' => $key,
            'order_channel' => SalesOrderChannels::DIRECT,
            'source_type' => $isFullYear ? 'annual' : 'range',
            'source_year' => $year,
            'source_month' => $isFullYear ? null : 1,
            'source_month_end' => $isFullYear ? null : $lastMonth,
            'version' => $version,
            'original_filename' => "独自受注（A＋B）{$year}年",
            // 実ファイルのハッシュは sales_direct_files にある。ここは会社内で一意であればよい
            'file_sha256' => hash('sha256', "direct|{$companyId}|{$key}|{$year}|{$version}|" . Str::uuid()),
            'status' => 'completed',
            'imported_by' => $userId,
            'imported_at' => now(),
            'order_count' => count($orders),
            'detail_count' => array_sum(array_map(fn ($o) => count($o['details']), $orders)),
            'total_amount' => array_sum(array_column($orders, 'amount')),
            'warnings' => null,
        ]);
    }

    private function insertOrders(SalesImport $import, array $orders): void
    {
        $now = now();
        foreach (array_chunk($orders, 300) as $chunk) {
            SalesOrder::insert(array_map(fn ($o) => [
                'sales_import_id' => $import->id,
                'order_number' => $o['order_number'],
                'client_name' => $o['client_name'],
                'product_name' => $o['product_name'],
                'plate_date' => $o['shipped_on'],
                'sales_year' => (int) substr($o['shipped_on'], 0, 4),
                'sales_month' => (int) substr($o['shipped_on'], 5, 2),
                'order_amount' => $o['amount'],
                // 明細との差は「（内訳なし）」の行で示すので、未配賦の警告は出さない
                'unallocated_amount' => 0,
                'created_at' => $now, 'updated_at' => $now,
            ], $chunk));
        }

        $ids = SalesOrder::where('sales_import_id', $import->id)->pluck('id', 'order_number');
        $details = [];
        foreach ($orders as $order) {
            $base = ['sales_order_id' => $ids[$order['order_number']], 'plate_date' => $order['shipped_on'], 'created_at' => $now, 'updated_at' => $now];
            foreach ($order['details'] as $line) {
                $detail = ['source_row_number' => $line['source_row_number']] + array_intersect_key($line, array_flip(self::LINE_FIELDS)) + $base;
                $detail['order_amount_component'] ??= 0;
                $details[] = $detail;
            }
            if (abs($order['gap']) > 0.001) {
                $details[] = ['source_row_number' => 0] + array_fill_keys(self::LINE_FIELDS, null) + $base;
                $last = array_key_last($details);
                $details[$last] = array_merge($details[$last], [
                    'client_name' => $order['client_name'], 'product_name' => $order['product_name'],
                    'category' => self::NO_BREAKDOWN_LABEL, 'item_name' => self::NO_BREAKDOWN_LABEL,
                    'line_amount' => $order['gap'], 'order_amount_component' => 0,
                ]);
            }
        }
        foreach (array_chunk($details, 300) as $chunk) {
            // 一括登録は列の並びがそろっている必要がある
            SalesOrderDetail::insert(array_map(function ($d) {
                ksort($d);

                return $d;
            }, $chunk));
        }
    }

    // ── 補助 ─────────────────────────────────────────────

    /** いま有効な独自の受注の件数（同じ受注Noは1件）と金額 */
    private function registeredTotals(int $companyId, int $year): array
    {
        $importIds = SalesActiveMonth::where('company_id', $companyId)->where('order_channel', SalesOrderChannels::DIRECT)
            ->where('sales_year', $year)->distinct()->pluck('sales_import_id', 'department_key');
        $orders = SalesOrder::whereIn('sales_import_id', $importIds->values());
        $unassigned = SalesOrder::where('sales_import_id', $importIds[SalesDepartments::UNASSIGNED] ?? 0);

        return [
            'order_count' => (clone $orders)->distinct()->count('order_number'),
            'total_amount' => (float) $orders->sum('order_amount'),
            'unassigned_count' => (clone $unassigned)->count(),
            'unassigned_amount' => (float) $unassigned->sum('order_amount'),
        ];
    }

    private function describeFile(int $companyId, array $file): array
    {
        $current = SalesDirectFile::where('company_id', $companyId)->where('kind', $file['kind'])
            ->where('department_key', $file['department_key'])->where('source_year', $file['year'])->where('is_current', true)->first();

        return [
            'filename' => $file['filename'],
            'kind' => $file['kind'],
            'department_label' => $file['department_key'] === null ? null : SalesDepartments::labelForKey($companyId, $file['department_key']),
            'year' => $file['year'],
            'row_count' => count($file['rows']),
            'order_count' => count(array_unique(array_column($file['rows'], 'order_number'))),
            'replaces' => $current !== null,
            'is_same_file' => $current?->file_sha256 === $file['sha256'],
        ];
    }

    private function targetKey(array $file): string
    {
        return "{$file['kind']}|{$file['department_key']}|{$file['year']}";
    }

    /** 確認から確定までの間に、別の取込がなかったかを見る目印 */
    private function stateMarker(int $companyId): int
    {
        return (int) SalesDirectFile::where('company_id', $companyId)->max('id');
    }

    private function cacheKey(string $token): string
    {
        return "sales_direct_preview:{$token}";
    }
}
