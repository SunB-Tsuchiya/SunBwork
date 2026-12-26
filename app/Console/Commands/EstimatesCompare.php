<?php

namespace App\Console\Commands;

use App\Services\Estimates\PriceHistory;
use Illuminate\Console\Command;

// Python版の引き当て結果(標準入力のJSON)と、PHP版の結果を比べる。件数だけを表示し、金額や品名は出さない。
// 使い方: 見積アプリ側の analysis/compare_php.py から呼ばれる。
class EstimatesCompare extends Command
{
    protected $signature = 'estimates:compare';

    protected $description = '単価の引き当てが Python 版と同じかを確かめる';

    public function handle(): int
    {
        $history = new PriceHistory;
        $total = $bad = $found = 0;
        $kinds = [];
        while (($line = fgets(STDIN)) !== false) {
            $case = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $got = $history->lookup($case['keys'], $case['before'], $case['n'], $case['strategy']);
            $total++;
            $found += $got !== null;
            if (! $this->same($case['expect'], $got)) {
                $bad++;
                $kind = $case['keys'][count($case['keys']) - 1][0].' / '.$case['strategy'];
                $kinds[$kind] = ($kinds[$kind] ?? 0) + 1;
            }
        }
        if (! $total) {
            $this->error('比べる条件が届きませんでした');

            return self::FAILURE;
        }
        $this->line('比べた条件: '.number_format($total).' 件(うち実績あり '.number_format($found).' 件)');
        if ($bad) {
            $this->error('一致しない条件: '.number_format($bad).' 件');
            foreach ($kinds as $kind => $count) {
                $this->line("  {$kind}: {$count}");
            }

            return self::FAILURE;
        }
        $this->info('すべて一致しました。');

        return self::SUCCESS;
    }

    private function same(?array $expect, ?array $got): bool
    {
        if ($expect === null || $got === null) {
            return $expect === null && $got === null;
        }
        foreach (['price', 'low', 'high'] as $field) {
            $a = $expect[$field];
            $b = $got[$field];
            if (is_string($a) || is_string($b)) {
                if ($a !== $b) {
                    return false;
                }
            } elseif (abs($a - $b) > 1e-9 * max(1.0, abs($a))) {
                return false;
            }
        }

        return $expect['count'] === $got['count'] && PriceHistory::keyText($expect['key']) === PriceHistory::keyText($got['key']);
    }
}
