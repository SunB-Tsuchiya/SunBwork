<?php

namespace App\Services\Ondemand;

/**
 * 得意先と案件の繰り返しの傾向を調べる。
 *
 * 返すのは件数と比率だけ。得意先名・品名・金額は結果に含めない（得意先は順位の記号にする）。
 */
class SeriesAnalysis
{
    /** 予想の検証を始める年（それより前は実績をためる期間） */
    private const TEST_FROM_YEAR = 2022;

    /**
     * @param  iterable<array<string, mixed>>  $lines  過去明細
     * @return array<int, array<string, mixed>> 受注ごと（日付順）
     */
    public function orders(iterable $lines): array
    {
        $orders = [];
        foreach ($lines as $line) {
            $key = $line['source_year'].'|'.($line['order_number'] ?? 'row'.$line['source_row_number']);
            $orders[$key] ??= [
                'client' => SeriesKey::client($line['client_name']),
                'client_name' => (string) $line['client_name'],
                'product' => (string) $line['product_name'],
                'date' => '',
                'total' => 0.0,
                'items' => [],
                'prices' => [],
                'lines' => [],
            ];
            $order = &$orders[$key];
            $order['date'] = max($order['date'], (string) $line['plate_date']);
            $order['total'] += (float) $line['line_amount'];
            $item = ($line['category'] ?? '').'|'.($line['item_name'] ?? '');
            $order['items'][$item] = true;
            if ((float) $line['line_amount'] > 0 && (float) $line['unit_price'] > 0) {
                $detail = implode('|', [$item, $line['part_name'] ?? '', $line['format_size'] ?? '', (float) $line['color_count']]);
                $order['prices'][$detail] = (float) $line['unit_price'];
                $order['lines'][] = [$detail, (float) ($line['quantity'] ?? 0), (float) $line['line_amount']];
            }
            unset($order);
        }

        $orders = array_values(array_filter($orders, fn ($o) => $o['total'] > 0 && $o['date'] !== ''));
        usort($orders, fn ($a, $b) => $a['date'] <=> $b['date']);

        return $orders;
    }

    /** @return array<string, array<string, string>> 見出し => [項目 => 件数や比率] */
    public function analyze(array $orders): array
    {
        $result = ['得意先の集中' => $this->concentration($orders)];

        foreach (SeriesKey::LEVELS as $level => $label) {
            $result["案件の繰り返し（{$label}）"] = $this->recurrence($orders, $level);
            $result["次の金額の予想（{$label}）"] = $this->backtest($orders, $level);
        }
        $result['前回の同じ時期の金額（季節・回数をまとめた案件内）'] = $this->sameSlot($orders);
        $result['台数が分かる場合: 同じ案件の直近の単価×台数'] = $this->byUnitPrice($orders, fn ($o) => $o['client'].'|'.SeriesKey::product($o['product'], 'case'));
        $result['台数が分かる場合: 同じ得意先の直近の単価×台数'] = $this->byUnitPrice($orders, fn ($o) => $o['client']);
        $result['前回からの変化（年を除くと同じ案件）'] = $this->changes($orders, 'year');

        foreach (array_slice($this->rankedClients($orders), 0, 5, true) as $rank => $client) {
            $own = array_values(array_filter($orders, fn ($o) => $o['client'] === $client));
            $name = chr(ord('A') + $rank).'社';
            $result["{$name}（季節・回数をまとめた案件）"] = $this->recurrence($own, 'case') + $this->backtest($own, 'case');
        }

        return $result;
    }

    /** 金額の大きい順の得意先キー */
    private function rankedClients(array $orders): array
    {
        $totals = [];
        foreach ($orders as $o) {
            $totals[$o['client']] = ($totals[$o['client']] ?? 0) + $o['total'];
        }
        arsort($totals);

        return array_map('strval', array_keys($totals));
    }

    private function concentration(array $orders): array
    {
        $ranked = $this->rankedClients($orders);
        $all = array_sum(array_column($orders, 'total'));
        $result = ['得意先の数' => (string) count($ranked), '受注の数（金額あり）' => (string) count($orders)];

        foreach ([1, 3, 5, 10, 20] as $n) {
            $top = array_flip(array_slice($ranked, 0, $n));
            $own = array_filter($orders, fn ($o) => isset($top[$o['client']]));
            $result["上位{$n}社"] = sprintf(
                '金額の %.1f%% / 受注の %.1f%%',
                $all > 0 ? array_sum(array_column($own, 'total')) / $all * 100 : 0,
                $orders ? count($own) / count($orders) * 100 : 0
            );
        }

        return $result;
    }

    private function group(array $orders, string $level): array
    {
        $series = [];
        foreach ($orders as $o) {
            $series[$o['client'].'|'.SeriesKey::product($o['product'], $level)][] = $o;
        }

        return $series;
    }

    private function recurrence(array $orders, string $level): array
    {
        $series = $this->group($orders, $level);
        $all = array_sum(array_column($orders, 'total'));
        $repeated = array_filter($series, fn ($s) => count($s) > 1);
        $sum = fn (array $groups) => array_sum(array_map(fn ($s) => array_sum(array_column($s, 'total')), $groups));
        $lines = fn (array $groups) => array_sum(array_map('count', $groups));

        $result = [
            '案件の数' => (string) count($series),
            '2回以上ある案件' => (string) count($repeated),
            'その受注の割合' => $this->rate($lines($repeated), count($orders)),
            'その金額の割合' => sprintf('%.1f%%', $all > 0 ? $sum($repeated) / $all * 100 : 0),
        ];
        foreach ([2, 3, 5, 7] as $years) {
            $long = array_filter($series, fn ($s) => count(array_unique(array_map(fn ($o) => substr($o['date'], 0, 4), $s))) >= $years);
            $result["{$years}年以上にまたがる案件の金額の割合"] = sprintf('%.1f%%', $all > 0 ? $sum($long) / $all * 100 : 0);
        }

        return $result;
    }

    /** 各受注を、それより前の同じ案件だけで予想して、ずれを測る */
    private function backtest(array $orders, string $level): array
    {
        $methods = ['前回と同じ' => 1, '直近3回の中央値' => 3];
        $errors = array_fill_keys(array_keys($methods), []);
        $targets = 0;

        foreach ($this->group($orders, $level) as $series) {
            foreach ($series as $order) {
                if ((int) substr($order['date'], 0, 4) < self::TEST_FROM_YEAR) {
                    continue;
                }
                $targets++;
                $past = array_values(array_filter($series, fn ($o) => $o['date'] < $order['date']));
                if ($past === []) {
                    continue;
                }
                foreach ($methods as $name => $n) {
                    $guess = $this->median(array_column(array_slice($past, -$n), 'total'));
                    $errors[$name][] = abs($guess - $order['total']) / $order['total'];
                }
            }
        }

        $covered = count($errors['前回と同じ']);
        $result = ['予想できた受注（前の実績がある）' => $this->rate($covered, $targets)];
        foreach ($errors as $name => $list) {
            $within = fn (float $limit) => $covered ? count(array_filter($list, fn ($e) => $e <= $limit)) / $covered * 100 : 0;
            $result[$name] = sprintf(
                '±10%%以内 %.1f%% / ±20%%以内 %.1f%% / ±50%%以内 %.1f%% / ずれの中央値 %.1f%%',
                $within(0.10), $within(0.20), $within(0.50), $covered ? $this->median($list) * 100 : 0
            );
        }

        return $result;
    }

    /** 同じ案件の、同じ時期（春季なら前の春季）の直近の金額で予想する */
    private function sameSlot(array $orders): array
    {
        $targets = 0;
        $errors = [];
        foreach ($this->group($orders, 'case') as $series) {
            foreach ($series as $order) {
                if ((int) substr($order['date'], 0, 4) < self::TEST_FROM_YEAR) {
                    continue;
                }
                $targets++;
                $slot = SeriesKey::slot($order['product']);
                $past = array_filter($series, fn ($o) => $o['date'] < $order['date'] && SeriesKey::slot($o['product']) === $slot);
                if ($past !== []) {
                    $errors[] = abs(end($past)['total'] - $order['total']) / $order['total'];
                }
            }
        }
        $covered = count($errors);
        $within = fn (float $limit) => $covered ? count(array_filter($errors, fn ($e) => $e <= $limit)) / $covered * 100 : 0;

        return [
            '予想できた受注' => $this->rate($covered, $targets),
            'その受注の予想' => sprintf(
                '±10%%以内 %.1f%% / ±20%%以内 %.1f%% / ずれの中央値 %.1f%%',
                $within(0.10), $within(0.20), $covered ? $this->median($errors) * 100 : 0
            ),
        ];
    }

    /** 今回の台数に、過去の同じ作業（分類・項目・部品・判型・色数）の直近の単価を掛けて予想する */
    private function byUnitPrice(array $orders, callable $groupKey): array
    {
        $groups = [];
        foreach ($orders as $o) {
            $groups[$groupKey($o)][] = $o;
        }

        $lines = $matchedLines = $targets = 0;
        $errors = [];
        foreach ($groups as $group) {
            $known = [];
            $waiting = [];
            foreach ($group as $order) {
                // 同じ日の受注は、互いの単価を使わない
                if ($waiting !== [] && $waiting[0]['date'] < $order['date']) {
                    foreach ($waiting as $past) {
                        $known = array_merge($known, $past['prices']);
                    }
                    $waiting = [];
                }
                $waiting[] = $order;
                if ((int) substr($order['date'], 0, 4) < self::TEST_FROM_YEAR) {
                    continue;
                }

                $targets++;
                $guess = 0.0;
                $all = true;
                foreach ($order['lines'] as [$detail, $quantity]) {
                    $lines++;
                    if (isset($known[$detail])) {
                        $matchedLines++;
                        $guess += $known[$detail] * $quantity;
                    } else {
                        $all = false;
                    }
                }
                if ($all) {
                    $errors[] = abs($guess - $order['total']) / $order['total'];
                }
            }
        }

        $covered = count($errors);
        $within = fn (float $limit) => $covered ? count(array_filter($errors, fn ($e) => $e <= $limit)) / $covered * 100 : 0;

        return [
            '過去の単価が見つかった行' => $this->rate($matchedLines, $lines),
            '全部の行に単価が見つかった受注' => $this->rate($covered, $targets),
            'その受注の予想' => sprintf(
                '±1%%以内 %.1f%% / ±10%%以内 %.1f%% / ±20%%以内 %.1f%% / ずれの中央値 %.1f%%',
                $within(0.01), $within(0.10), $within(0.20), $covered ? $this->median($errors) * 100 : 0
            ),
        ];
    }

    private function changes(array $orders, string $level): array
    {
        $same = $up = $down = $pairs = $similar = 0;
        $price = ['same' => 0, 'up' => 0, 'down' => 0];
        $priceByYear = [];

        foreach ($this->group($orders, $level) as $series) {
            for ($i = 1; $i < count($series); $i++) {
                [$prev, $now] = [$series[$i - 1], $series[$i]];
                $pairs++;
                $ratio = $now['total'] / $prev['total'];
                abs($ratio - 1) <= 0.01 ? $same++ : ($ratio > 1 ? $up++ : $down++);

                $common = count(array_intersect_key($now['items'], $prev['items']));
                $union = count($now['items'] + $prev['items']);
                $similar += $union > 0 && $common / $union >= 0.8 ? 1 : 0;

                $year = substr($now['date'], 0, 4).'年';
                foreach (array_intersect_key($now['prices'], $prev['prices']) as $key => $value) {
                    $change = abs($value - $prev['prices'][$key]) < 0.005 ? 'same' : ($value > $prev['prices'][$key] ? 'up' : 'down');
                    $price[$change]++;
                    $priceByYear[$year] ??= ['all' => 0, 'up' => 0, 'down' => 0];
                    $priceByYear[$year]['all']++;
                    if ($change !== 'same') {
                        $priceByYear[$year][$change]++;
                    }
                }
            }
        }

        $priceTotal = array_sum($price);
        $result = [
            '比べた回数' => (string) $pairs,
            '金額がほぼ同じ（±1%）' => $this->rate($same, $pairs),
            '金額が増えた' => $this->rate($up, $pairs),
            '金額が減った' => $this->rate($down, $pairs),
            '作業の構成がほぼ同じ（8割以上一致）' => $this->rate($similar, $pairs),
            '同じ作業の単価: 変わらない' => $this->rate($price['same'], $priceTotal),
            '同じ作業の単価: 上がった' => $this->rate($price['up'], $priceTotal),
            '同じ作業の単価: 下がった' => $this->rate($price['down'], $priceTotal),
        ];
        ksort($priceByYear);
        foreach ($priceByYear as $year => $c) {
            $result["{$year}の単価"] = sprintf('上がった %.1f%% / 下がった %.1f%%', $c['up'] / $c['all'] * 100, $c['down'] / $c['all'] * 100);
        }

        return $result;
    }

    private function median(array $values): float
    {
        sort($values);
        $n = count($values);

        return $n === 0 ? 0.0 : ($values[intdiv($n - 1, 2)] + $values[intdiv($n, 2)]) / 2;
    }

    private function rate(int $count, int $total): string
    {
        return $total === 0 ? '-' : sprintf('%.1f%%（%d件）', $count / $total * 100, $count);
    }
}
