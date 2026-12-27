<?php

namespace App\Services\SunA\Sales\Estimates;

// 見積書の1行分の単価を実績から引く。Python版 analysis/quote.py の unit_price / describe / basis と同じ結果にする。
class PriceLookup
{
    public function __construct(private PriceHistory $history, private array $hikes = []) {}

    /**
     * @param  array  $row  ['sec' => production|plate|print|paper|finishing|freight, 'name', 'ban', 'thick', 'qty']
     * @return array|null price, low, high, count, key と、区分ごとの項目(perSheet, sheetPrice, flat, hike)
     */
    public function unitPrice(array $row, string $sizeLabel, string $asOf): ?array
    {
        $sec = $row['sec'] ?? null;
        $name = preg_replace('/[\p{Z}\s]+/u', '', (string) ($row['name'] ?? ''));
        if ($name === '') {
            return null;
        }
        $qty = (float) ($row['qty'] ?? 0);
        $extra = [];

        switch ($sec) {
            case 'production':
                $keys = [['prod', $name, 'g_j', KeyRules::bucket($sizeLabel), ''], ['prod', $name, 'g_j', null, '']];
                break;
            case 'plate':
                $keys = [['plate', $name]];
                break;
            case 'print':
                $found = $this->history->lookup([['regime', $name, $qty > 0 ? KeyRules::band($qty) : null], ['regime', $name, null]], $asOf, 20, 'mode');
                $regime = $found['price'] ?? 'ge';
                $keys = [['print', $name, $regime]];
                $extra = ['perSheet' => $regime === 'lt'];
                break;
            case 'paper':
                return $this->paperPrice($name, (string) ($row['ban'] ?? ''), (string) ($row['thick'] ?? ''), $asOf);
            case 'finishing':
                $item = KeyRules::classify($name)[1];
                if ($qty > 0) {
                    $found = $this->history->lookup([['fin_unit', $item, KeyRules::band($qty)], ['fin_unit', $item, null]], $asOf);
                    if ($found) {
                        return $found + ['flat' => false];
                    }
                }
                $keys = [['fin_amt', $item]];
                $extra = ['flat' => true];
                break;
            case 'freight':
                $keys = [['fin_amt', "配送($name)"]];
                break;
            default:
                return null;
        }
        $found = $this->history->lookup($keys, $asOf);

        return $found ? $found + $extra : null;
    }

    // per_1000 = 枚単価(＠)、per_qty = kg単価
    private function paperPrice(string $name, string $ban, string $thick, string $asOf): ?array
    {
        $lower = mb_strtolower($thick);
        $modes = str_ends_with($lower, 'kg') || str_ends_with($lower, 'ｋｇ') ? ['per_qty', 'per_1000'] : ['per_1000', 'per_qty'];
        foreach ($modes as $mode) {
            $found = $this->history->lookup([['paper', $name, $ban, $thick, $mode], ['paper', $name, $ban, null, $mode]], $asOf, 1, 'last');
            if (! $found) {
                continue;
            }
            $out = $found + ['sheetPrice' => $mode === 'per_1000'];
            $records = $this->history->history($found['key'], $asOf);
            $recorded = $records[count($records) - 1][0];
            if (PriceHike::applied($this->hikes, $name, $recorded, $asOf)) {
                $up = PriceHike::factor($this->hikes, $name, $recorded, $asOf);
                $out['price'] = $found['price'] * $up;
                $out['low'] = $found['low'] * $up;
                $out['high'] = $found['high'] * $up;
                $out['hike'] = ['percent' => round(($up - 1) * 100, 1), 'base' => $found['price'], 'date' => $recorded];
            }

            return $out;
        }

        return null;
    }

    /** 単価をどの条件の実績から引いたか。[条件, 引き方] */
    public static function describe(array $key): array
    {
        switch ($key[0]) {
            case 'prod':
                $size = $key[3] ? (explode(':', $key[3], 2)[1] ?? $key[3]) : '全サイズ';

                return ["制作「{$key[1]}」/ 仕上がりサイズの区分 {$size}", '直近5件の中央値'];
            case 'plate':
                return ["刷版「{$key[1]}」", '直近5件の中央値'];
            case 'print':
                return ["印刷「{$key[1]}」/ ".($key[2] === 'lt' ? '1通しあたりの単価' : '1台・1色あたりの単価'), '直近5件の中央値'];
            case 'paper':
                $thick = $key[3] ?: '厚みは問わない';

                return ["用紙「{$key[1]}」{$key[2]}判 {$thick} / ".($key[4] === 'per_1000' ? '枚単価' : 'kg単価'), '直前の1件'];
            case 'fin_unit':
                return ["加工「{$key[1]}」/ 数量帯 ".($key[2] ?: '問わない').' / 1個あたり', '直近5件の中央値'];
            default:
                return ["「{$key[1]}」/ 一式の金額", '直近5件の中央値'];
        }
    }

    /** 1行の単価の根拠: 条件、直近の実績、年ごとの中央値(直近4年) */
    public function basis(array $row, string $sizeLabel, string $asOf, int $limit = 12): array
    {
        $found = $this->unitPrice($row, $sizeLabel, $asOf);
        if (! $found) {
            return ['found' => false];
        }
        $records = $this->history->history($found['key'], $asOf);
        $years = [];
        foreach ($records as [$date, $value]) {
            $years[substr($date, 0, 4)][] = $value;
        }
        ksort($years);
        $recent = [];
        foreach (array_reverse(array_slice($records, -$limit)) as [$date, $value, $estimate]) {
            $item = ['date' => $date, 'value' => $value, 'eid' => $estimate];
            if ($found['key'][0] === 'paper') {
                $up = PriceHike::factor($this->hikes, $found['key'][1], $date, $asOf);
                if ($up != 1.0) {
                    $item['adjusted'] = $value * $up;
                }
            }
            $recent[] = $item;
        }
        [$condition, $method] = self::describe($found['key']);
        $byYear = [];
        foreach (array_slice($years, -4, null, true) as $year => $values) {
            sort($values);
            $n = count($values);
            $median = $n % 2 ? $values[intdiv($n, 2)] : ($values[$n / 2 - 1] + $values[$n / 2]) / 2;
            $byYear[] = [(string) $year, $median, $n];
        }

        return ['found' => true, 'price' => $found['price'], 'low' => $found['low'], 'high' => $found['high'],
            'condition' => $condition, 'method' => $method, 'total' => count($records), 'years' => $byYear,
            'recent' => $recent, 'hike' => $found['hike'] ?? null];
    }
}
