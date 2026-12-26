<?php

namespace App\Services\Ondemand;

use App\Models\Ondemand\OndemandHistoryLine;

/**
 * 作業の内容に合う直近の単価を、過去の実績から引く。
 * 同じ案件 → 同じ得意先 → 全体 の順。部品名まで一致するものがなければ、部品名を除いて探す。
 */
class PriceBook
{
    private const RECENT = 5;

    /**
     * @param  array<int, array<string, mixed>>  $rows  category, item_name, part_name, format_size, color_count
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
        // 行ごとに全件をなめないよう、部品名を除いたキーで分けておく
        $byWork = $candidates->groupBy(fn ($c) => $this->workKey((array) $c));

        return array_map(function (array $row) use ($byWork, $names, $jobs) {
            $same = $byWork->get($this->workKey($row));
            if ($same === null) {
                return null;
            }
            $withPart = $same->filter(fn ($c) => (string) $c->part_name === (string) ($row['part_name'] ?? ''));

            foreach ([[$withPart, false], [$same, true]] as [$list, $ignoredPart]) {
                $tiers = [
                    'job' => $list->filter(fn ($c) => isset($jobs[$c->source_year.'|'.($c->order_number ?? 'row'.$c->source_row_number)])),
                    'client' => $list->filter(fn ($c) => isset($names[$c->client_name])),
                    'all' => $list,
                ];
                foreach ($tiers as $source => $found) {
                    if ($found->isNotEmpty()) {
                        return $this->result($source, $found, $tiers['client']->first(), $ignoredPart);
                    }
                }
            }

            return null;
        }, $rows);
    }

    private function result(string $source, $found, ?object $clientLatest, bool $ignoredPart): array
    {
        $latest = $found->first();
        $price = (float) $latest->unit_price;
        $date = (string) $latest->plate_date;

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
            'newer' => $newer,
            'count' => $found->count(),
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

    private function workKey(array $line): string
    {
        return implode('|', [
            $line['category'] ?? '', $line['item_name'] ?? '', $line['format_size'] ?? '',
            (float) ($line['color_count'] ?? 0),
        ]);
    }
}
