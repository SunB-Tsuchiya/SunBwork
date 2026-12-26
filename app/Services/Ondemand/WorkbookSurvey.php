<?php

namespace App\Services\Ondemand;

/**
 * オンデマンドの作業明細の構造調査。
 *
 * 実データを扱うため、返すのは件数と比率だけにする。
 * 得意先名・品名・分類名・金額などの値は、結果に含めない。
 */
class WorkbookSurvey
{
    private const COLUMNS = [
        'order_number' => '受注No',
        'client_name' => '得意先名',
        'product_name' => '品名',
        'part_name' => '部品名',
        'category' => '分類',
        'item_name' => '項目',
        'progress' => '進行',
        'remarks' => '備考',
        'format_size' => '判型',
        'color_count' => '色数',
        'quantity' => '台数',
        'unit_price' => '単価',
        'line_amount' => '金額',
        'order_amount_component' => '受注金額',
        'plate_date' => 'SB下版日',
    ];

    /** 掛け算・合計の一致とみなす差（円） */
    private const TOLERANCE = 1.0;

    /**
     * @param  array<int, array<string, mixed>>  $rows  SalesWorkbookReader の rows
     * @return array<string, array<string, string>> 見出し => [項目 => 件数や比率]
     */
    public function survey(array $rows): array
    {
        $total = count($rows);

        return [
            '件数' => $this->counts($rows),
            '空欄の割合' => $this->emptyRates($rows, $total),
            '台数×単価=金額' => $this->multiplication($rows, $total),
            '金額が0以下の行の内訳' => $this->zeroOrLess($rows),
            '不一致の行の内訳（重複あり）' => $this->mismatches($rows),
            '不一致の分類への偏り' => $this->mismatchByCategory($rows),
            '受注金額の入り方' => $this->orderAmounts($rows),
            '下版日の年ごとの行数' => $this->years($rows),
        ];
    }

    private function counts(array $rows): array
    {
        $orders = $this->groupByOrder($rows);
        $sizes = ['1行' => 0, '2～3行' => 0, '4～9行' => 0, '10行以上' => 0];
        foreach ($orders as $lines) {
            $n = count($lines);
            $sizes[$n === 1 ? '1行' : ($n <= 3 ? '2～3行' : ($n <= 9 ? '4～9行' : '10行以上'))]++;
        }

        $result = ['明細の行数' => (string) count($rows), '受注の数' => (string) count($orders)];
        foreach ($sizes as $label => $count) {
            $result["受注あたり{$label}"] = (string) $count;
        }
        foreach (['category', 'item_name', 'format_size', 'color_count', 'part_name'] as $key) {
            $distinct = array_unique(array_map('strval', array_filter(array_column($rows, $key), fn ($v) => $v !== null)));
            $result[self::COLUMNS[$key].'の種類'] = (string) count($distinct);
        }

        return $result;
    }

    private function emptyRates(array $rows, int $total): array
    {
        $result = [];
        foreach (self::COLUMNS as $key => $label) {
            $empty = count(array_filter($rows, fn ($row) => ($row[$key] ?? null) === null));
            $result[$label] = $this->rate($empty, $total);
        }

        return $result;
    }

    private function multiplication(array $rows, int $total): array
    {
        $match = $mismatch = $missing = $zeroOrLess = 0;
        /** @var array<string, array{0: int, 1: int}> $byCategory 分類 => [一致, 対象] */
        $byCategory = [];

        foreach ($rows as $row) {
            $amount = $row['line_amount'] ?? null;
            if ($amount !== null && $amount <= 0) {
                $zeroOrLess++;
            }
            if ($amount === null || ($row['quantity'] ?? null) === null || ($row['unit_price'] ?? null) === null) {
                $missing++;

                continue;
            }

            $ok = abs($row['quantity'] * $row['unit_price'] - $amount) <= self::TOLERANCE;
            $ok ? $match++ : $mismatch++;

            $category = (string) ($row['category'] ?? '');
            $byCategory[$category] ??= [0, 0];
            $byCategory[$category][0] += $ok ? 1 : 0;
            $byCategory[$category][1]++;
        }

        // 分類の名前は出さず、一致率の帯ごとの数だけを出す
        $bands = ['ほぼ一致（95%以上）' => 0, '一部一致（5～95%）' => 0, 'ほぼ不一致（5%未満）' => 0];
        foreach ($byCategory as [$ok, $count]) {
            $ratio = $ok / $count;
            $bands[$ratio >= 0.95 ? 'ほぼ一致（95%以上）' : ($ratio >= 0.05 ? '一部一致（5～95%）' : 'ほぼ不一致（5%未満）')]++;
        }

        $result = [
            '一致' => $this->rate($match, $total),
            '不一致' => $this->rate($mismatch, $total),
            '台数・単価・金額のどれかが空欄' => $this->rate($missing, $total),
            '金額が0以下' => $this->rate($zeroOrLess, $total),
        ];
        foreach ($bands as $label => $count) {
            $result["分類の数: {$label}"] = (string) $count;
        }

        return $result;
    }

    private function zeroOrLess(array $rows): array
    {
        $target = array_filter($rows, fn ($r) => $r['line_amount'] !== null && $r['line_amount'] <= 0);
        $zero = array_filter($target, fn ($r) => (float) $r['line_amount'] === 0.0);
        $minus = array_filter($target, fn ($r) => $r['line_amount'] < 0);

        $count = fn (array $lines, callable $f) => $this->rate(count(array_filter($lines, $f)), count($lines));

        return [
            '0円の行' => $this->rate(count($zero), count($target)),
            'マイナスの行' => $this->rate(count($minus), count($target)),
            '0円のうち: 単価も0' => $count($zero, fn ($r) => (float) $r['unit_price'] === 0.0),
            '0円のうち: 単価あり・台数0' => $count($zero, fn ($r) => (float) $r['unit_price'] !== 0.0 && (float) $r['quantity'] === 0.0),
            '0円のうち: 単価も台数もある' => $count($zero, fn ($r) => (float) $r['unit_price'] !== 0.0 && (float) $r['quantity'] !== 0.0),
            'マイナスのうち: 単価がマイナス' => $count($minus, fn ($r) => $r['unit_price'] < 0),
            'マイナスのうち: 台数がマイナス' => $count($minus, fn ($r) => $r['quantity'] < 0),
        ];
    }

    private function mismatches(array $rows): array
    {
        $target = array_filter($rows, fn ($r) => $this->isMismatch($r));
        $count = fn (callable $f) => $this->rate(count(array_filter($target, $f)), count($target));
        $diff = fn ($r) => $r['line_amount'] - $r['quantity'] * $r['unit_price'];

        return [
            '差が10円以内（丸め）' => $count(fn ($r) => abs($diff($r)) <= 10),
            '差が10円超～100円以内' => $count(fn ($r) => abs($diff($r)) > 10 && abs($diff($r)) <= 100),
            '差が100円超' => $count(fn ($r) => abs($diff($r)) > 100),
            '金額の方が大きい' => $count(fn ($r) => $diff($r) > 0),
            '金額の方が小さい' => $count(fn ($r) => $diff($r) < 0),
            '金額が0（単価と台数はある）' => $count(fn ($r) => (float) $r['line_amount'] === 0.0),
            '単価が0で金額がある（一式など）' => $count(fn ($r) => (float) $r['unit_price'] === 0.0),
            '台数が0で金額がある' => $count(fn ($r) => (float) $r['quantity'] === 0.0 && (float) $r['line_amount'] !== 0.0),
            '台数が1' => $count(fn ($r) => (float) $r['quantity'] === 1.0),
            '金額 = 単価（台数を掛けていない）' => $count(fn ($r) => (float) $r['unit_price'] !== 0.0 && abs($r['line_amount'] - $r['unit_price']) <= self::TOLERANCE),
        ];
    }

    /** 分類の名前は出さず、不一致の多い順の占める割合だけを出す */
    private function mismatchByCategory(array $rows): array
    {
        $categories = [];
        foreach ($rows as $row) {
            $key = (string) ($row['category'] ?? '');
            $categories[$key] ??= ['lines' => 0, 'mismatch' => 0];
            $categories[$key]['lines']++;
            $categories[$key]['mismatch'] += $this->isMismatch($row) ? 1 : 0;
        }
        usort($categories, fn ($a, $b) => [$b['mismatch'], $b['lines']] <=> [$a['mismatch'], $a['lines']]);

        $result = [];
        foreach ($categories as $i => $c) {
            $result['不一致が'.($i + 1).'番目に多い分類'] = sprintf(
                '全%d行のうち不一致 %s',
                $c['lines'],
                $this->rate($c['mismatch'], $c['lines'])
            );
        }

        return $result;
    }

    private function isMismatch(array $row): bool
    {
        return $row['line_amount'] !== null && $row['quantity'] !== null && $row['unit_price'] !== null
            && abs($row['quantity'] * $row['unit_price'] - $row['line_amount']) > self::TOLERANCE;
    }

    private function orderAmounts(array $rows): array
    {
        $orders = $this->groupByOrder($rows);
        $multi = array_filter($orders, fn ($lines) => count($lines) > 1);

        $oneRow = $allRows = $someRows = $none = 0;
        foreach ($multi as $lines) {
            $filled = count(array_filter($lines, fn ($row) => (float) ($row['order_amount_component'] ?? 0) != 0.0));
            if ($filled === 0) {
                $none++;
            } elseif ($filled === 1) {
                $oneRow++;
            } elseif ($filled === count($lines)) {
                $allRows++;
            } else {
                $someRows++;
            }
        }

        $sumEqualsSum = $sumEqualsMax = $lineEquals = 0;
        foreach ($orders as $lines) {
            $lineSum = array_sum(array_map(fn ($r) => (float) ($r['line_amount'] ?? 0), $lines));
            $components = array_map(fn ($r) => (float) ($r['order_amount_component'] ?? 0), $lines);
            $sumEqualsSum += abs($lineSum - array_sum($components)) <= self::TOLERANCE ? 1 : 0;
            $sumEqualsMax += abs($lineSum - max($components)) <= self::TOLERANCE ? 1 : 0;
            $lineEquals += count(array_filter(
                $lines,
                fn ($r) => abs((float) ($r['line_amount'] ?? 0) - (float) ($r['order_amount_component'] ?? 0)) <= self::TOLERANCE
            ));
        }

        $orderCount = count($orders);
        $multiCount = count($multi);

        return [
            '複数行の受注: 1行だけに入る' => $this->rate($oneRow, $multiCount),
            '複数行の受注: 全部の行に入る' => $this->rate($allRows, $multiCount),
            '複数行の受注: 一部の行に入る' => $this->rate($someRows, $multiCount),
            '複数行の受注: どの行も空か0' => $this->rate($none, $multiCount),
            '金額の合計 = 受注金額の合計（受注ごと）' => $this->rate($sumEqualsSum, $orderCount),
            '金額の合計 = 受注金額の最大値（受注ごと）' => $this->rate($sumEqualsMax, $orderCount),
            '金額 = 受注金額（行ごと）' => $this->rate($lineEquals, count($rows)),
        ];
    }

    private function years(array $rows): array
    {
        $years = [];
        foreach ($rows as $row) {
            $year = isset($row['plate_date']) ? substr($row['plate_date'], 0, 4).'年' : '日付なし';
            $years[$year] = ($years[$year] ?? 0) + 1;
        }
        ksort($years);

        return array_map('strval', $years);
    }

    /** 受注Noが空の行は、1行ずつ別の受注として数える */
    private function groupByOrder(array $rows): array
    {
        $orders = [];
        foreach ($rows as $i => $row) {
            $key = ($row['order_number'] ?? null) === null ? "\0{$i}" : (string) $row['order_number'];
            $orders[$key][] = $row;
        }

        return $orders;
    }

    private function rate(int $count, int $total): string
    {
        return $total === 0 ? '-' : sprintf('%.1f%%（%d件）', $count / $total * 100, $count);
    }
}
