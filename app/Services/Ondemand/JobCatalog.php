<?php

namespace App\Services\Ondemand;

use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandJobOverride;
use Illuminate\Support\Collection;

/** 過去明細を「得意先 → 案件 → 受注」にまとめ、次の金額の試算の元を作る */
class JobCatalog
{
    private const ORDER_KEY = "COALESCE(order_number, CONCAT('row', source_row_number))";

    /** @return array<int, array<string, mixed>> 金額の大きい順 */
    public function clients(int $companyId): array
    {
        $clients = [];
        foreach ($this->orderQuery($companyId)->addSelect('client_name')->groupBy('client_name')->get() as $row) {
            $hash = $this->clientHash($row->client_name);
            $clients[$hash] ??= ['id' => $hash, 'name' => (string) $row->client_name, 'orders' => 0, 'total' => 0.0, 'last_date' => ''];
            $clients[$hash]['orders']++;
            $clients[$hash]['total'] += (float) $row->total;
            if ((string) $row->date >= $clients[$hash]['last_date']) {
                $clients[$hash]['last_date'] = (string) $row->date;
                $clients[$hash]['name'] = (string) $row->client_name;
            }
        }
        usort($clients, fn ($a, $b) => $b['total'] <=> $a['total']);

        return $clients;
    }

    /**
     * 得意先の受注（日付順）。金額が0の受注は除く。
     *
     * @return array{name: string, names: array<int, string>, orders: array<int, array<string, mixed>>}|null
     */
    public function client(int $companyId, string $clientHash): ?array
    {
        $names = OndemandHistoryLine::query()->active($companyId)->distinct()->pluck('client_name')
            ->filter(fn ($name) => $this->clientHash($name) === $clientHash)->values()->all();
        if ($names === []) {
            return null;
        }

        $overrides = OndemandJobOverride::where('company_id', $companyId)->where('client_hash', $clientHash)
            ->pluck('job_hash', 'product_hash');

        $orders = $this->orderQuery($companyId)->whereIn('client_name', $names)
            ->selectRaw('MAX(product_name) as product, MIN(id) as ref, COUNT(*) as line_count')
            ->get()
            ->map(function ($row) use ($overrides) {
                $productHash = sha1(SeriesKey::product($row->product, 'exact'));

                return [
                    'ref' => (int) $row->ref,
                    'source_year' => (int) $row->source_year,
                    'order_key' => (string) $row->order_key,
                    'product' => (string) $row->product,
                    'product_hash' => $productHash,
                    'job' => $overrides[$productHash] ?? sha1(SeriesKey::product($row->product, 'case')),
                    'slot' => SeriesKey::slot($row->product),
                    'date' => (string) $row->date,
                    'year' => (int) substr((string) $row->date, 0, 4),
                    'total' => (float) $row->total,
                    'line_count' => (int) $row->line_count,
                ];
            })
            ->sortBy([['date', 'asc'], ['ref', 'asc']])->values()->all();

        return ['name' => (string) end($names), 'names' => $names, 'orders' => $orders];
    }

    /** @return array<int, array<string, mixed>> 金額の大きい順の案件 */
    public function jobs(array $orders): array
    {
        return collect($orders)->groupBy('job')->map(function (Collection $list, string $hash) {
            $last = $list->last();

            return [
                'id' => $hash,
                'name' => $last['product'],
                'count' => $list->count(),
                'total' => $list->sum('total'),
                'last_date' => $last['date'],
                'last_total' => $last['total'],
                'years' => $list->groupBy('year')->map(fn ($y) => ['count' => $y->count(), 'total' => $y->sum('total')])->all(),
            ];
        })->sortByDesc('total')->values()->all();
    }

    /** 受注の明細 */
    public function lines(int $companyId, array $order): Collection
    {
        return OndemandHistoryLine::query()->active($companyId)
            ->where('source_year', $order['source_year'])
            ->whereRaw(self::ORDER_KEY.' = ?', [$order['order_key']])
            ->orderBy('source_row_number')
            ->get();
    }

    /**
     * 元にする受注の明細に、直近の単価を付ける。
     * 単価は 同じ案件 → 同じ得意先 → 全体 の順で探す。
     */
    public function trial(int $companyId, array $client, array $jobOrders, array $base): array
    {
        $lines = $this->lines($companyId, $base);

        $candidates = OndemandHistoryLine::query()->active($companyId)->priceable()
            ->whereIn('item_name', $lines->pluck('item_name')->filter()->unique()->values())
            ->orderByDesc('plate_date')->orderByDesc('id')
            ->toBase()
            ->get(['source_year', 'order_number', 'source_row_number', 'client_name', 'category', 'item_name', 'part_name', 'format_size', 'color_count', 'unit_price', 'plate_date']);

        $jobKeys = array_flip(array_map(fn ($o) => $o['source_year'].'|'.$o['order_key'], $jobOrders));
        $names = array_flip($client['names']);

        $tiers = ['job' => [], 'client' => [], 'all' => []];
        foreach ($candidates as $c) {
            $detail = $this->detailKey($c);
            $found = ['price' => (float) $c->unit_price, 'date' => (string) $c->plate_date];
            if (isset($jobKeys[$c->source_year.'|'.($c->order_number ?? 'row'.$c->source_row_number)])) {
                $tiers['job'][$detail] ??= $found;
            }
            if (isset($names[$c->client_name])) {
                $tiers['client'][$detail] ??= $found;
            }
            $tiers['all'][$detail] ??= $found;
        }

        return $lines->map(function (OndemandHistoryLine $line) use ($tiers) {
            $detail = $this->detailKey($line);
            $source = null;
            foreach (['job', 'client', 'all'] as $tier) {
                if (isset($tiers[$tier][$detail])) {
                    $source = $tier;
                    break;
                }
            }
            $suggested = $source ? $tiers[$source][$detail] : null;

            // 得意先の単価の方が新しく、金額が違うときは知らせる
            $newer = $tiers['client'][$detail] ?? null;
            if (! $suggested || ! $newer || $newer['date'] <= $suggested['date'] || $newer['price'] === $suggested['price']) {
                $newer = null;
            }

            return [
                'id' => $line->id,
                'part_name' => $line->part_name,
                'category' => $line->category,
                'item_name' => $line->item_name,
                'format_size' => $line->format_size,
                'color_count' => $line->color_count === null ? null : (float) $line->color_count,
                'remarks' => $line->remarks,
                'quantity' => (float) $line->quantity,
                'base_unit_price' => (float) $line->unit_price,
                'base_amount' => (float) $line->line_amount,
                'unit_price' => $suggested['price'] ?? (float) $line->unit_price,
                'price_source' => $source,
                'price_date' => $suggested['date'] ?? null,
                'newer' => $newer,
            ];
        })->values()->all();
    }

    public function clientHash(?string $name): string
    {
        return sha1(SeriesKey::client($name));
    }

    private function detailKey(object $line): string
    {
        return implode('|', [$line->category, $line->item_name, $line->part_name, $line->format_size, (float) $line->color_count]);
    }

    private function orderQuery(int $companyId)
    {
        return OndemandHistoryLine::query()->active($companyId)->toBase()
            ->selectRaw('source_year, '.self::ORDER_KEY.' as order_key, SUM(line_amount) as total, MAX(plate_date) as date')
            ->groupBy('source_year', 'order_key')
            ->havingRaw('SUM(line_amount) > 0');
    }
}
