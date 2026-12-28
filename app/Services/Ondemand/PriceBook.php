<?php

namespace App\Services\Ondemand;

use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandPriceSetting;
use Carbon\CarbonImmutable;

/**
 * 作業の内容に合う単価を、過去の実績から引く。直近2年でよく使う単価(同じ数なら新しい方)。
 * 同じ案件 → 得意先の部数が近いもの → 得意先 → 全体の部数が近いもの → 全体 の順。
 * 部品名まで一致するものがなければ部品名を除き、直近2年になければ全部の期間から探す。
 * 用紙だけは、設定した月数(初めは6か月)の実績を先に使い、なければ直近2年、全部の期間の順に探す。
 */
class PriceBook
{
    private const RECENT = 5;

    private const YEARS = 2;

    /** 部数の区切り: 1、2〜10、11〜50、51〜100、101〜500、501〜1,000、1,001以上 */
    private const BANDS = [1, 10, 50, 100, 500, 1000];

    /**
     * @param  array<int, array<string, mixed>>  $rows  category, item_name, part_name, format_size, quantity
     * @param  array<int, string>  $clientNames  得意先の表記(取り込んだ明細のとおり)
     * @param  array<int, string>  $jobKeys  案件の受注("年|受注No")
     * @param  string|null  $asOf  この日より前の実績だけを使う(Y-m-d)
     * @return array<int, array<string, mixed>|null> $rows と同じ並び
     */
    public function lookup(int $companyId, array $rows, array $clientNames = [], array $jobKeys = [], ?string $asOf = null): array
    {
        $items = array_values(array_unique(array_filter(array_column($rows, 'item_name'))));
        $candidates = $items === [] ? collect() : OndemandHistoryLine::query()->active($companyId)->priceable()
            ->whereIn('item_name', $items)
            ->when($asOf, fn ($q) => $q->where('plate_date', '<', $asOf))
            ->orderByDesc('plate_date')->orderByDesc('id')
            ->toBase()
            ->get(['source_year', 'order_number', 'source_row_number', 'client_name', 'product_name', 'category',
                'item_name', 'part_name', 'format_size', 'color_count', 'quantity', 'unit_price', 'plate_date']);

        $names = array_flip($clientNames);
        $jobs = array_flip($jobKeys);
        $base = $asOf ? CarbonImmutable::parse($asOf) : CarbonImmutable::now('Asia/Tokyo');
        $since = $base->subYears(self::YEARS)->format('Y-m-d');
        $months = OndemandPriceSetting::paperMonths($companyId);
        $paperSince = $base->subMonthsNoOverflow($months)->format('Y-m-d');
        // 行ごとに全件をなめないよう、部品名を除いたキーで分けておく
        $byWork = $candidates->groupBy(fn ($c) => $this->workKey((array) $c));

        return array_map(function (array $row) use ($byWork, $names, $jobs, $since, $months, $paperSince) {
            $same = $byWork->get($this->workKey($row));
            if ($same === null) {
                return null;
            }
            $band = self::band($row['quantity'] ?? null);
            $withPart = $same->filter(fn ($c) => (string) $c->part_name === (string) ($row['part_name'] ?? ''));
            $from = fn ($list, string $date) => $list->filter(fn ($c) => (string) $c->plate_date >= $date);
            $paper = OndemandPriceSetting::isPaper($row['category'] ?? '');

            // [候補, 部品名を除いたか, 参照する期間より前か]
            $steps = $paper
                ? [[$from($withPart, $paperSince), false, false], [$from($same, $paperSince), true, false], [$from($withPart, $since), false, true], [$from($same, $since), true, true]]
                : [[$from($withPart, $since), false, false], [$from($same, $since), true, false]];
            array_push($steps, [$withPart, false, true], [$same, true, true]);

            foreach ($steps as [$list, $ignoredPart, $old]) {
                $client = $list->filter(fn ($c) => isset($names[$c->client_name]));
                $near = fn ($found) => $band === null ? $found->take(0) : $found->filter(fn ($c) => self::band($c->quantity) === $band);
                $tiers = [
                    ['job', false, $list->filter(fn ($c) => isset($jobs[$c->source_year.'|'.($c->order_number ?? 'row'.$c->source_row_number)]))],
                    ['client', true, $near($client)],
                    ['client', false, $client],
                    ['all', true, $near($list)],
                    ['all', false, $list],
                ];
                foreach ($tiers as [$source, $banded, $found]) {
                    if ($found->isNotEmpty()) {
                        return $this->result($source, $found, $client->first(), $ignoredPart) + ['banded' => $banded, 'old' => $old, 'paper_months' => $paper ? $months : null];
                    }
                }
            }

            return null;
        }, $rows);
    }

    private function result(string $source, $found, ?object $clientLatest, bool $ignoredPart): array
    {
        // $found は新しい順。一番多い単価を選び、同じ数なら先に出た(新しい)方
        $byPrice = $found->groupBy(fn ($c) => number_format((float) $c->unit_price, 4, '.', ''));
        $used = $byPrice->first();
        foreach ($byPrice as $group) {
            if ($group->count() > $used->count()) {
                $used = $group;
            }
        }
        $price = (float) $used->first()->unit_price;
        $date = (string) $used->first()->plate_date;

        // いちばん新しい実績の単価が違うときは知らせる
        $last = $found->first();
        $latest = (float) $last->unit_price !== $price ? ['price' => (float) $last->unit_price, 'date' => (string) $last->plate_date] : null;

        // 得意先の単価の方が新しく、金額が違うときは知らせる
        $newer = null;
        if ($clientLatest && (string) $clientLatest->plate_date > $date && (float) $clientLatest->unit_price !== $price) {
            $newer = ['price' => (float) $clientLatest->unit_price, 'date' => (string) $clientLatest->plate_date];
        }

        return [
            'price' => $price,
            'date' => $date,
            'source' => $source,
            'ignored_part' => $ignoredPart,
            'latest' => $latest,
            'newer' => $newer,
            // 「前回」の単価。得意先の実績があればその直近
            'last' => (float) ($clientLatest ?? $last)->unit_price,
            'count' => $found->count(),
            'matches' => $used->count(),
            'min' => (float) $found->min('unit_price'),
            'max' => (float) $found->max('unit_price'),
            'recent' => $found->take(self::RECENT)->map(fn ($c) => [
                'date' => (string) $c->plate_date,
                'client' => $c->client_name,
                'product' => $c->product_name,
                'quantity' => (float) $c->quantity,
                'price' => (float) $c->unit_price,
            ])->values()->all(),
        ];
    }

    public static function band(mixed $quantity): ?int
    {
        $value = (float) str_replace(',', '', (string) $quantity);

        return $value > 0 ? count(array_filter(self::BANDS, fn ($limit) => $value > $limit)) : null;
    }

    private function workKey(array $line): string
    {
        // 色数は使わない。色は項目名に含まれ、色数の列は未入力(0)や食い違いがあるため
        return implode('|', [$line['category'] ?? '', $line['item_name'] ?? '', $line['format_size'] ?? '']);
    }
}
