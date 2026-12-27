<?php

namespace App\Services\SunA\Sales\Estimates;

use Illuminate\Support\Facades\DB;
use Normalizer;

// 似た過去の仕事を探して、下書きにする行の情報を返す。Python版 analysis/similar.py と同じ結果にする。
// 単価は下書きには使わず(画面がいまの実績で引き直す)、当時の値は参考として渡す。
class SimilarJobs
{
    /** @param  array<int, array>  $estimates  見積id => 見積(lines を含む) */
    public function __construct(private array $estimates) {}

    /** 見積用DBから、1つのモデルの実績を読み込む。$id を指定すると、その1件だけ */
    public static function load(int $modelId = 1, ?int $id = null): self
    {
        $db = DB::connection('estimates');
        $text = fn ($v): string => preg_replace('/^[\p{Z}\s]+|[\p{Z}\s]+$/u', '', str_replace(["\t", "\n"], ' ', (string) $v));

        $estimates = [];
        $heads = $db->table('suna_est_estimates')->where('model_id', $modelId)->where('source', 'import')->whereIn('family', ['A', 'B'])
            ->when($id !== null, fn ($q) => $q->where('id', $id))
            ->get(['id', 'estimated_on', 'size_label', 'copies', 'color_spec', 'title', 'finishing_summary', 'freight', 'adjustment', 'recon_ok']);
        foreach ($heads as $h) {
            $estimates[(int) $h->id] = ['id' => (int) $h->id, 'date' => (string) $h->estimated_on, 'size' => $text($h->size_label),
                'copies' => (int) $h->copies, 'color' => $text($h->color_spec), 'title' => $text($h->title),
                'finishing' => $text($h->finishing_summary), 'freight' => (float) $h->freight, 'adjust' => (float) $h->adjustment,
                'ok' => (int) $h->recon_ok, 'lines' => [], 'dropped' => 0];
        }

        $lines = $db->table('suna_est_lines as l')->join('suna_est_estimates as e', 'e.id', '=', 'l.estimate_id')
            ->where('e.model_id', $modelId)->where('e.source', 'import')->whereIn('e.family', ['A', 'B'])->where('l.stated_amount', '<>', 0)
            ->when($id !== null, fn ($q) => $q->where('l.estimate_id', $id))
            ->orderBy('l.estimate_id')->orderBy('l.seq')
            ->select(['l.estimate_id', 'l.section', 'l.name', 'l.calc_mode', 'l.colors', 'l.extra_colors', 'l.units', 'l.impositions',
                'l.quantity', 'l.reams', 'l.unit_price', 'l.stated_amount', 'l.matched', 'l.remark'])
            ->cursor();
        foreach ($lines as $l) {
            $key = (int) $l->estimate_id;
            if (! isset($estimates[$key])) {
                continue;
            }
            if ((int) $l->matched !== 1) {
                $estimates[$key]['dropped']++;

                continue;
            }
            $estimates[$key]['lines'][] = ['sec' => $l->section, 'name' => $text($l->name), 'mode' => (string) $l->calc_mode,
                'colors' => (float) $l->colors, 'extra' => (float) $l->extra_colors, 'units' => (float) $l->units,
                't' => (float) $l->impositions, 'quantity' => (float) $l->quantity, 'reams' => (float) $l->reams,
                'price' => (float) $l->unit_price, 'amount' => (float) $l->stated_amount, 'remark' => $text($l->remark)];
        }

        return new self($estimates);
    }

    private static function norm(?string $s): string
    {
        return preg_replace('/[\p{Z}\s]+/u', '', mb_strtolower(Normalizer::normalize($s ?? '', Normalizer::FORM_KC)));
    }

    public function search(string $size = '', int $copies = 0, string $color = '', string $word = '', int $limit = 15): array
    {
        $sizeN = self::norm($size);
        $colorN = self::norm($color);
        $words = array_map(self::norm(...), preg_split('/[\p{Z}\s]+/u', $word, -1, PREG_SPLIT_NO_EMPTY));
        $class = $size !== '' ? KeyRules::bucket($size) : '';

        $scored = [];
        foreach ($this->estimates as $e) {
            if (! $e['lines']) {
                continue;
            }
            $text = self::norm($e['title'].$e['finishing']);
            foreach ($words as $w) {
                if (! str_contains($text, $w)) {
                    continue 2;
                }
            }
            $score = 0.0;
            if ($sizeN !== '') {
                if (str_starts_with(self::norm($e['size']), $sizeN)) {
                    $score += 3;
                } elseif (! str_starts_with($class, '0') && KeyRules::bucket($e['size']) === $class) {
                    $score += 1.5;
                }
            }
            if ($copies && $e['copies']) {
                $score += max(0.0, 3 - abs(log($e['copies'] / $copies, 2)));
            }
            if ($colorN !== '' && str_starts_with(self::norm($e['color']), $colorN)) {
                $score += 1.5;
            }
            $score += 0.5 * $e['ok'];
            $scored[] = [$score, $e['date'], $e['id']];
        }
        // 点数、日付、番号の大きい順
        usort($scored, fn (array $a, array $b) => ($b[0] <=> $a[0]) ?: strcmp($b[1], $a[1]) ?: ($b[2] <=> $a[2]));

        $out = $seen = [];
        foreach ($scored as [, , $id]) {
            $e = $this->estimates[$id];
            $key = serialize([$e['title'], $e['size'], $e['copies'], $e['color']]); // 同じ内容の繰り返しは新しい1件だけ
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $total = array_sum(array_column($e['lines'], 'amount')) + $e['freight'] + $e['adjust'];
            $out[] = array_intersect_key($e, array_flip(['id', 'date', 'size', 'copies', 'color', 'title', 'finishing']))
                + ['total' => (int) round($total), 'rows' => count($e['lines']), 'dropped' => $e['dropped']];
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    // 画面の見積書の式(制作=色×台×単価、加工=数量×単価)と違う行は、金額が合うように台数・数量を読み替える
    private static function fit(array $d): array
    {
        $price = $d['price'];
        $amount = $d['amount'];
        if (! $price) {
            return $d;
        }
        if ($d['sec'] === 'production' && $d['mode'] !== 'g_j') {
            $units = $d['colors'] ? $amount / ($price * $d['colors']) : 0;
            if ($units && abs($units - round($units)) < 0.01) {
                $d['units'] = round($units);
            } else {
                $d['colors'] = 1;
                $d['units'] = round($amount / $price, 2);
            }
            $d['mode'] = 'g_j';
        } elseif ($d['sec'] === 'finishing' && ! in_array($d['mode'], ['flat', 'per_unit'], true)) {
            $d['quantity'] = round($amount / $price, 2);
            $d['mode'] = 'per_unit';
        } elseif ($d['sec'] === 'paper' && ! in_array($d['mode'], ['per_1000', 'per_qty'], true)) {
            $d['check'] = true; // 用紙の特殊な式は読み替えず、確認してもらう
        }

        return $d;
    }

    public function detail(int $id): ?array
    {
        $e = $this->estimates[$id] ?? null;
        if (! $e) {
            return null;
        }
        $lines = [];
        foreach ($e['lines'] as $x) {
            $d = self::fit($x);
            if ($x['sec'] === 'paper') {
                [$d['ban'], $d['thick']] = KeyRules::paperSpec($x['remark']);
            } elseif ($x['sec'] === 'finishing' && $x['name'] !== '') {
                [$category, $item, $dest] = KeyRules::classify($x['name']);
                if ($category === '運賃・配送' && str_starts_with($item, '配送(') && $dest !== '') {
                    $d['dest'] = $dest;
                }
            }
            $lines[] = $d;
        }

        return array_intersect_key($e, array_flip(['id', 'date', 'size', 'copies', 'color', 'title', 'finishing', 'freight', 'adjust', 'dropped']))
            + ['lines' => $lines];
    }
}
