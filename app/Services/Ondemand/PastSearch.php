<?php

namespace App\Services\Ondemand;

use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandJobNote;
use App\Models\Ondemand\OndemandJobOverride;
use App\Models\User;
use Carbon\CarbonImmutable;

/** 「過去の案件」の検索画面に渡すデータ。絞り込みは画面側でするので、案件をまとめて1回で渡す */
class PastSearch
{
    private const ORDER_KEY = "COALESCE(order_number, CONCAT('row', source_row_number))";

    /** そろそろ来る案件: 予想日が「今日の14日前」から「60日後」まで */
    private const BEFORE_DAYS = 14;

    private const AFTER_DAYS = 60;

    /** 予想日の前後この日数に受注があれば、もう来たとみなす */
    private const DONE_DAYS = 60;

    public function __construct(private JobCatalog $catalog) {}

    public function build(int $companyId, CarbonImmutable $today): array
    {
        $data = $this->collect($companyId);
        $list = [];
        foreach ($data['jobs'] as $job) {
            // 画面には [明細ID, 日付, 金額, 時期の表記] だけを新しい順で渡す
            $job['orders'] = array_map(fn ($o) => array_slice($o, 0, 4), array_reverse($job['orders']));
            $list[] = $job;
        }

        return [
            'clients' => array_values(array_map(fn ($c) => ['id' => $c['id'], 'name' => $c['name']], $data['clients'])),
            'items' => $data['items'],
            'jobs' => $list,
            'upcoming' => $this->upcoming($list, $today),
            'dataUntil' => $data['dataUntil'],
        ];
    }

    /**
     * 過去の受注を案件にまとめる。案件のキーは「得意先|案件」、
     * 受注は古い順で [明細ID, 日付, 金額, 時期の表記, 品名, 可変の受験票の品名(なければ null)]。
     * 可変の受験票 = 品名に受験票があり、明細にバリアブルの作業がある受注(発送だけの受注は含めない)。
     */
    public function collect(int $companyId): array
    {
        // 受注ごとの品目
        $items = [];
        $orderItems = [];
        $rows = OndemandHistoryLine::query()->active($companyId)->toBase()
            ->selectRaw('source_year, '.self::ORDER_KEY.' as order_key, item_name')
            ->whereNotNull('item_name')->distinct()->cursor();
        foreach ($rows as $row) {
            $items[$row->item_name] ??= count($items);
            $orderItems[$row->source_year.'|'.$row->order_key][] = $items[$row->item_name];
        }

        $overrides = OndemandJobOverride::where('company_id', $companyId)->get(['client_hash', 'product_hash', 'job_hash'])
            ->mapWithKeys(fn ($o) => [$o->client_hash.'|'.$o->product_hash => $o->job_hash])->all();

        $orders = OndemandHistoryLine::query()->active($companyId)->toBase()
            ->selectRaw('source_year, '.self::ORDER_KEY.' as order_key, SUM(line_amount) as total, MAX(plate_date) as date, '
                .'MAX(client_name) as client_name, MAX(product_name) as product, MIN(id) as ref, '
                ."MAX(CASE WHEN product_name LIKE '%受験票%' THEN product_name END) as exam_product, "
                ."MAX(CASE WHEN item_name LIKE '%バリアブル%' THEN 1 ELSE 0 END) as has_variable")
            ->groupBy('source_year', 'order_key')
            ->havingRaw('SUM(line_amount) > 0')
            ->orderBy('date')->orderBy('ref')
            ->get();

        $clients = [];
        $clientHashes = [];
        $jobs = [];
        $dataUntil = '';
        foreach ($orders as $row) {
            $name = (string) $row->client_name;
            $client = $clientHashes[$name] ??= $this->catalog->clientHash($name);
            $product = (string) $row->product;
            $job = $overrides[$client.'|'.sha1(SeriesKey::product($product, 'exact'))] ?? sha1(SeriesKey::product($product, 'case'));
            $date = substr((string) $row->date, 0, 10);

            $clients[$client] ??= ['id' => $client, 'name' => $name, 'index' => count($clients)];
            $clients[$client]['name'] = $name; // 日付順なので、最後が直近の表記
            $key = $client.'|'.$job;
            $jobs[$key] ??= ['c' => $clients[$client]['index'], 'id' => $job, 'name' => $product, 'items' => [], 'orders' => []];
            $jobs[$key]['name'] = $product;
            $jobs[$key]['items'] += array_flip($orderItems[$row->source_year.'|'.$row->order_key] ?? []);
            $jobs[$key]['orders'][] = [(int) $row->ref, $date, (float) $row->total, SeriesKey::slot($product), $product, $row->has_variable ? $row->exam_product : null];
            $dataUntil = max($dataUntil, $date);
        }

        $notes = $this->notes($companyId);
        foreach ($jobs as $key => $job) {
            $jobs[$key]['items'] = array_keys($job['items']);
            $jobs[$key]['memo'] = $notes[$key] ?? null;
        }

        return [
            'clients' => array_values($clients),
            'items' => array_map('strval', array_keys($items)),
            'jobs' => $jobs,
            'dataUntil' => $dataUntil,
        ];
    }

    /**
     * 1年前・2年前の同じころに受注があって、今回まだない案件。予想日の早い順。
     *
     * @return array<int, array{job: int, expected: string, last: string, years: int}>
     */
    public function upcoming(array $jobs, CarbonImmutable $today): array
    {
        $from = $today->startOfDay()->subDays(self::BEFORE_DAYS);
        $to = $today->startOfDay()->addDays(self::AFTER_DAYS);
        $found = [];
        foreach ($jobs as $index => $job) {
            $dates = array_map(fn ($o) => CarbonImmutable::parse($o[1]), $job['orders']);
            foreach ([1, 2] as $years) {
                foreach ($dates as $i => $date) {
                    $expected = $date->addYearsNoOverflow($years);
                    if (! $expected->betweenIncluded($from, $to)) {
                        continue;
                    }
                    foreach ($dates as $other) {
                        if (abs($other->diffInDays($expected)) <= self::DONE_DAYS) {
                            continue 2;
                        }
                    }
                    $found[$index] = ['job' => $index, 'expected' => $expected->format('Y-m-d'), 'last' => $job['orders'][$i][1], 'years' => $years];

                    continue 3;
                }
            }
        }
        usort($found, fn ($a, $b) => $a['expected'] <=> $b['expected']);

        return $found;
    }

    /** @return array<string, array{note: string, by: string, at: string}> キーは「得意先|案件」 */
    public function notes(int $companyId): array
    {
        $notes = OndemandJobNote::where('company_id', $companyId)->get();
        $names = User::whereIn('id', $notes->pluck('updated_by')->filter())->pluck('name', 'id');

        return $notes->mapWithKeys(fn ($n) => [$n->client_hash.'|'.$n->job_hash => [
            'note' => $n->note, 'by' => $names[$n->updated_by] ?? '', 'at' => $n->updated_at->format('Y-m-d'),
        ]])->all();
    }

    /** 受注(明細の先頭)が属する案件のメモ。なければ空文字 */
    public function noteForLine(int $companyId, OndemandHistoryLine $line): string
    {
        $client = $this->catalog->clientHash($line->client_name);
        $job = OndemandJobOverride::where('company_id', $companyId)->where('client_hash', $client)
            ->where('product_hash', sha1(SeriesKey::product($line->product_name, 'exact')))->value('job_hash')
            ?? sha1(SeriesKey::product($line->product_name, 'case'));

        return (string) OndemandJobNote::where(['company_id' => $companyId, 'client_hash' => $client, 'job_hash' => $job])->value('note');
    }
}
