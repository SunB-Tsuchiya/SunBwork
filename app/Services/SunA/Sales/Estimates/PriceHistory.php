<?php

namespace App\Services\SunA\Sales\Estimates;

use Closure;
use Illuminate\Support\Facades\DB;

// 過去の実績から「ある日付時点の近似単価」を引く。Python版 estimator/price_model.py と同じ結果になるようにする。
// 実績は見積用DBの表 suna_est_price_obs(取り込みのときに Python 版が作る)。指定日より前の実績だけを使う。
class PriceHistory
{
    /** @var array<string, list<array{0:string,1:float|string,2:int|null}>> */
    private array $cache = [];

    private Closure $loader;

    /** @param  Closure|null  $loader  キーの文字列を受け取り、[日付, 値, 見積id] を古い順に返す(テストで差し替える) */
    public function __construct(?Closure $loader = null, int $modelId = 1)
    {
        $this->loader = $loader ?? fn (string $key): array => DB::connection('estimates')
            ->table('suna_est_price_obs')
            ->where('model_id', $modelId)
            ->where('key_json', $key)
            ->orderBy('seq')
            ->get(['obs_date', 'value_num', 'value_text', 'estimate_id'])
            ->map(fn ($r) => [
                (string) $r->obs_date,
                $r->value_text ?? (float) $r->value_num,
                $r->estimate_id === null ? null : (int) $r->estimate_id,
            ])
            ->all();
    }

    /** 引き当てキーを、表の key_json と同じ文字列にする */
    public static function keyText(array $key): string
    {
        return json_encode(array_values($key), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR);
    }

    /** date < before の全件 [日付, 値, 見積id](古い順)。根拠の表示用 */
    public function history(array $key, string $before): array
    {
        $text = self::keyText($key);
        $all = $this->cache[$text] ??= ($this->loader)($text);

        return array_values(array_filter($all, fn (array $o) => strcmp($o[0], $before) < 0));
    }

    /**
     * keys を順に試し、最初に実績のあったキーで引く。無ければ null。
     * strategy: median=直近n件の中央値 / last=直前の1件 / mode=直近n件の最頻値(同数なら新しい方)
     *
     * @return array{price:float|string, low:float|string, high:float|string, key:array, count:int}|null
     */
    public function lookup(array $keys, string $before, int $n = 5, string $strategy = 'median'): ?array
    {
        foreach ($keys as $key) {
            $values = array_column(array_slice($this->history($key, $before), -$n), 1);
            if (! $values) {
                continue;
            }
            $point = match ($strategy) {
                'last' => $values[count($values) - 1],
                'mode' => self::mode($values),
                default => self::median($values),
            };
            if (is_string($point)) { // 区分などの文字列は範囲なし
                return ['price' => $point, 'low' => $point, 'high' => $point, 'key' => $key, 'count' => count($values)];
            }
            [$low, $high] = count($values) >= 3
                ? [self::percentile($values, 0.25), self::percentile($values, 0.75)]
                : [min($values), max($values)];

            return ['price' => $point, 'low' => min($low, $point), 'high' => max($high, $point), 'key' => $key, 'count' => count($values)];
        }

        return null;
    }

    private static function median(array $values): float
    {
        sort($values);
        $count = count($values);
        $half = intdiv($count, 2);

        return $count % 2 ? (float) $values[$half] : ($values[$half - 1] + $values[$half]) / 2;
    }

    private static function mode(array $values): float|string
    {
        // 小数は配列のキーにできないので、文字列にして数える
        $counts = array_count_values(array_map('serialize', $values));
        $top = max($counts);
        foreach (array_reverse($values) as $value) {
            if ($counts[serialize($value)] === $top) {
                return $value;
            }
        }

        return $values[count($values) - 1];
    }

    private static function percentile(array $values, float $q): float
    {
        sort($values);
        $k = (count($values) - 1) * $q;
        $f = (int) $k;
        $c = min($f + 1, count($values) - 1);

        return $values[$f] + ($values[$c] - $values[$f]) * ($k - $f);
    }
}
