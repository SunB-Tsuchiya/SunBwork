<?php

namespace App\Services\Ondemand;

use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandPriceEntry;
use App\Models\Ondemand\OndemandPriceMaster;
use App\Models\Ondemand\OndemandPriceSetting;
use App\Models\Ondemand\OndemandSettlement;
use Carbon\CarbonImmutable;

/** 単価マスター: 下書きの作成、見積への反映、精算とのずれ、まとめて値上げ */
class PriceMaster
{
    /** 下書きにするのは、直近2年でこの行数以上ある項目 */
    private const DRAFT_MIN = 5;

    /** 部数の区切りごと・得意先ごとの単価を作る最低の行数 */
    private const PART_MIN = 3;

    /** 適用開始日が「最初から」の単価 */
    public const FROM_START = '2000-01-01';

    public static function workHash(?string $category, ?string $item, ?string $size): string
    {
        return sha1(implode('|', [(string) $category, (string) $item, (string) $size]));
    }

    public static function clientKey(?string $name): string
    {
        return mb_substr(SeriesKey::client($name), 0, 191);
    }

    /**
     * その日に効いている単価。得意先+部数 → 得意先 → 全体の部数 → 全体 の順。
     *
     * @param  iterable<OndemandPriceEntry>  $entries
     */
    public function priceAt(iterable $entries, string $clientKey, ?int $band, string $date): ?OndemandPriceEntry
    {
        $current = [];
        foreach ($entries as $e) {
            $from = substr((string) $e->valid_from, 0, 10);
            $k = $e->client_key.'|'.$e->band;
            if ($from <= $date && (! isset($current[$k]) || $from > substr((string) $current[$k]->valid_from, 0, 10))) {
                $current[$k] = $e;
            }
        }
        $keys = [];
        foreach (array_unique([$clientKey, '']) as $client) {
            if ($band !== null) {
                $keys[] = $client.'|'.$band;
            }
            $keys[] = $client.'|-1';
        }
        foreach ($keys as $k) {
            if (isset($current[$k])) {
                return $current[$k];
            }
        }

        return null;
    }

    /** 確認済みの項目があれば、引き当ての結果に master を付ける */
    public function apply(int $companyId, array $rows, array $found, ?string $client, ?string $date): array
    {
        $hashes = array_map(fn ($r) => self::workHash($r['category'] ?? '', $r['item_name'] ?? '', $r['format_size'] ?? ''), $rows);
        $masters = OndemandPriceMaster::with('entries')->where('company_id', $companyId)
            ->where('status', OndemandPriceMaster::CONFIRMED)->whereIn('work_hash', array_unique($hashes))->get()->keyBy('work_hash');
        $date ??= CarbonImmutable::now('Asia/Tokyo')->format('Y-m-d');
        $clientKey = self::clientKey($client);

        foreach ($rows as $i => $row) {
            $master = $masters->get($hashes[$i]);
            $entry = $master ? $this->priceAt($master->entries, $clientKey, PriceBook::band($row['quantity'] ?? null), $date) : null;
            if (! $entry) {
                continue;
            }
            $found[$i] ??= ['price' => $entry->price, 'date' => '', 'source' => 'all', 'count' => 0, 'latest' => null, 'last' => null, 'recent' => []];
            $found[$i]['master'] = ['price' => $entry->price, 'valid_from' => substr((string) $entry->valid_from, 0, 10), 'client' => $entry->client_key !== '', 'banded' => $entry->band >= 0];
        }

        return $found;
    }

    /** 過去データから下書き(未確認)を作る。すでにある項目は変えない。作った件数を返す */
    public function draft(int $companyId, int $userId, CarbonImmutable $today): int
    {
        $lines = OndemandHistoryLine::query()->active($companyId)->priceable()
            ->whereNotNull('item_name')->whereBetween('plate_date', [$today->subYears(2)->format('Y-m-d'), $today->format('Y-m-d')])
            ->orderByDesc('plate_date')->orderByDesc('id')->toBase()
            ->get(['category', 'item_name', 'format_size', 'client_name', 'quantity', 'unit_price']);

        $works = [];
        $clientKeys = [];
        foreach ($lines as $l) {
            $hash = self::workHash($l->category, $l->item_name, $l->format_size);
            $name = (string) $l->client_name;
            $works[$hash][] = [
                'client' => $clientKeys[$name] ??= self::clientKey($name), 'name' => $name,
                'band' => PriceBook::band($l->quantity), 'price' => number_format((float) $l->unit_price, 4, '.', ''),
                'work' => [(string) $l->category, (string) $l->item_name, (string) $l->format_size],
            ];
        }
        $existing = OndemandPriceMaster::where('company_id', $companyId)->pluck('work_hash')->flip();
        $created = 0;

        foreach ($works as $hash => $rows) {
            if (count($rows) < self::DRAFT_MIN || $existing->has($hash)) {
                continue;
            }
            [$general] = $this->mode($rows);
            $bands = [];
            foreach ($this->groupBy($rows, 'band') as $band => $group) {
                [$price, $count] = $this->mode($group);
                if ($band !== '' && count($group) >= self::PART_MIN && $price !== $general && $count * 2 >= count($group)) {
                    $bands[$band] = $price;
                }
            }
            $expected = fn (array $r) => $bands[$r['band'] ?? ''] ?? $general;
            $clients = [];
            foreach ($this->groupBy($rows, 'client') as $key => $group) {
                [$price, $count] = $this->mode($group);
                $fits = count(array_filter($group, fn ($r) => $r['price'] === $expected($r)));
                // 全体の単価では半分も当たらず、その得意先の単価がほぼ決まっているとき
                if ($key !== '' && count($group) >= self::PART_MIN && $price !== $general && $count * 10 >= count($group) * 7 && $fits * 2 < count($group)) {
                    $clients[$key] = [$group[0]['name'], $price];
                }
            }
            $hit = count(array_filter($rows, fn ($r) => $r['price'] === ($clients[$r['client']][1] ?? $expected($r))));
            $steady = $hit * 10 >= count($rows) * 8 ? 'high' : ($hit * 2 >= count($rows) ? 'mid' : 'low');
            [$category, $item, $size] = $rows[0]['work'];

            $master = OndemandPriceMaster::create([
                'company_id' => $companyId, 'work_hash' => $hash, 'category' => $category, 'item_name' => $item, 'format_size' => $size,
                // 揃っていない項目は、初めから固定しない
                'status' => $steady === 'low' ? OndemandPriceMaster::FREE : OndemandPriceMaster::UNCHECKED,
                'steady' => $steady, 'line_count' => count($rows), 'updated_by' => $userId,
            ]);
            $base = ['valid_from' => self::FROM_START, 'created_by' => $userId];
            $master->entries()->create($base + ['price' => $general]);
            foreach ($bands as $band => $price) {
                $master->entries()->create($base + ['band' => $band, 'price' => $price]);
            }
            foreach ($clients as $key => [$name, $price]) {
                $master->entries()->create($base + ['client_key' => $key, 'client_name' => $name, 'price' => $price]);
            }
            $created++;
        }

        return $created;
    }

    /**
     * 用紙の項目ごとの、直近の実績でよく使う単価(得意先と部数は分けない)。
     *
     * @return array<string, array{price: float, count: int}> 項目のハッシュ => 単価と件数
     */
    public function recentPaper(int $companyId, int $months, CarbonImmutable $today): array
    {
        $lines = OndemandHistoryLine::query()->active($companyId)->priceable()
            ->whereNotNull('item_name')->where('category', 'like', '%用紙%')
            ->whereBetween('plate_date', [$today->subMonthsNoOverflow($months)->format('Y-m-d'), $today->format('Y-m-d')])
            ->orderByDesc('plate_date')->orderByDesc('id')->toBase()
            ->get(['category', 'item_name', 'format_size', 'unit_price']);

        $works = [];
        foreach ($lines as $l) {
            if (OndemandPriceSetting::isPaper($l->category)) {
                $works[self::workHash($l->category, $l->item_name, $l->format_size)][] = ['price' => number_format((float) $l->unit_price, 4, '.', '')];
            }
        }

        return array_map(function (array $rows) {
            [$price] = $this->mode($rows);

            return ['price' => (float) $price, 'count' => count($rows)];
        }, $works);
    }

    /**
     * 直近6か月の確定した精算で、確認済みの単価と違う行。項目ごとに新しい順。
     *
     * @return array<int, array<int, array{date: string, client: string, price: float, master: float}>>
     */
    public function mismatches(int $companyId, $masters, CarbonImmutable $today): array
    {
        $byHash = $masters->where('status', OndemandPriceMaster::CONFIRMED)->keyBy('work_hash');
        $found = [];
        $settlements = OndemandSettlement::where('company_id', $companyId)->where('confirmed', true)
            ->where('updated_at', '>=', $today->subMonths(6))->orderByDesc('updated_at')->get();
        foreach ($settlements as $settlement) {
            $data = json_decode($settlement->data, true) ?: [];
            $client = is_string($data['client'] ?? null) ? $data['client'] : '';
            $date = substr((string) ($settlement->plate_date ?: $settlement->updated_at), 0, 10);
            foreach ($data['rows'] ?? [] as $row) {
                $master = $byHash->get(self::workHash($row['category'] ?? '', $row['name'] ?? '', $row['size'] ?? ''));
                if (! $master || ! empty($row['removed']) || ! is_numeric($row['price'] ?? null)) {
                    continue;
                }
                $entry = $this->priceAt($master->entries, self::clientKey($client), PriceBook::band($row['qty'] ?? null), $date);
                if ($entry && abs($entry->price - (float) $row['price']) >= 0.005) {
                    $found[$master->id][] = ['date' => $date, 'client' => $client, 'price' => (float) $row['price'], 'master' => $entry->price];
                }
            }
        }

        return $found;
    }

    /**
     * まとめて値上げの内容。適用開始日に効いている単価を、率と端数の指定で直す。
     *
     * @return array<int, array{master_id: int, item: string, size: string, client_key: string, client_name: string, band: int, before: float, after: float}>
     */
    public function raised($masters, float $rate, float $unit, string $rounding, string $from): array
    {
        $changes = [];
        foreach ($masters as $master) {
            $current = [];
            foreach ($master->entries->sortBy(fn ($e) => substr((string) $e->valid_from, 0, 10)) as $e) {
                if (substr((string) $e->valid_from, 0, 10) <= $from) {
                    $current[$e->client_key.'|'.$e->band] = $e;
                }
            }
            foreach ($current as $e) {
                $value = $e->price * (100 + $rate) / 100 / $unit;
                $value = match ($rounding) {
                    'ceil' => ceil($value - 1e-7),
                    'floor' => floor($value + 1e-7),
                    default => round($value),
                };
                $changes[] = [
                    'master_id' => $master->id, 'item' => $master->item_name, 'size' => $master->format_size,
                    'client_key' => $e->client_key, 'client_name' => $e->client_name, 'band' => $e->band,
                    'before' => $e->price, 'after' => round($value * $unit, 4),
                ];
            }
        }

        return $changes;
    }

    /** 単価を1件入れる。同じ対象・同じ開始日なら上書き */
    public function put(int $masterId, string $clientName, int $band, float $price, string $from, int $userId): void
    {
        $key = $clientName === '' ? '' : self::clientKey($clientName);
        $entry = OndemandPriceEntry::where(['master_id' => $masterId, 'client_key' => $key, 'band' => $band])->whereDate('valid_from', $from)->first()
            ?? new OndemandPriceEntry(['master_id' => $masterId, 'client_key' => $key, 'band' => $band, 'valid_from' => $from]);
        $entry->fill(['client_name' => $clientName, 'price' => $price, 'created_by' => $userId])->save();
    }

    /** 一番多い単価と、その件数。行は新しい順なので、同じ数なら新しい方 */
    private function mode(array $rows): array
    {
        $counts = [];
        foreach ($rows as $r) {
            $counts[$r['price']] = ($counts[$r['price']] ?? 0) + 1;
        }
        $top = max($counts);

        return [(string) array_search($top, $counts, true), $top];
    }

    private function groupBy(array $rows, string $key): array
    {
        $groups = [];
        foreach ($rows as $r) {
            $groups[$r[$key] ?? ''][] = $r;
        }

        return $groups;
    }
}
