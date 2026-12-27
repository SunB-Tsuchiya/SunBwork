<?php

namespace App\Console\Commands;

use App\Services\SunA\Sales\Estimates\KeyRules;
use App\Services\SunA\Sales\Estimates\PriceHistory;
use App\Services\SunA\Sales\Estimates\PriceLookup;
use App\Services\SunA\Sales\Estimates\SimilarJobs;
use Illuminate\Console\Command;

// Python版の結果(標準入力のJSON。1行に1条件)と、PHP版の結果を比べる。件数だけを表示し、金額や品名は出さない。
// 使い方: 見積アプリ側の analysis/compare_php.py から呼ばれる。
class EstimatesCompare extends Command
{
    protected $signature = 'estimates:compare {--model=1 : モデルの番号}';

    protected $description = '単価の引き当てが Python 版と同じかを確かめる';

    private const LABELS = ['rules' => 'キーを作る決まり', 'lookup' => '価格履歴', 'unit' => '1行分の単価', 'basis' => '単価の根拠', 'similar' => '似た仕事の検索', 'past' => '似た仕事の下書き', 'spec' => '用紙の規格の読み取り'];

    public function handle(): int
    {
        $model = (int) $this->option('model');
        $history = new PriceHistory(null, $model);
        $total = $bad = [];
        $jobs = null; // 似た仕事の比較で、最初に使うときに読み込む
        while (($line = fgets(STDIN)) !== false) {
            $case = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $type = $case['type'];
            if ($type === 'similar' || $type === 'past') {
                $jobs ??= SimilarJobs::load($model);
            }
            $got = match ($type) {
                'rules' => [
                    'bucket' => KeyRules::bucket($case['size']),
                    'classify' => KeyRules::classify($case['name']),
                    'band' => KeyRules::band((float) $case['qty']),
                ],
                'similar' => $jobs->search($case['size'], $case['copies'], $case['color'], $case['word']),
                'past' => $jobs->detail($case['id']),
                'spec' => KeyRules::paperSpec($case['remark']),
                'lookup' => $history->lookup($case['keys'], $case['before'], $case['n'], $case['strategy']),
                'unit' => (new PriceLookup($history, $case['hikes']))->unitPrice($case['row'], $case['size'], $case['before']),
                'basis' => (new PriceLookup($history, $case['hikes']))->basis($case['row'], $case['size'], $case['before']),
            };
            $total[$type] = ($total[$type] ?? 0) + 1;
            if (! $this->same($case['expect'], $got)) {
                $bad[$type] = ($bad[$type] ?? 0) + 1;
            }
        }
        if (! $total) {
            $this->error('比べる条件が届きませんでした');

            return self::FAILURE;
        }
        foreach ($total as $type => $count) {
            $this->line(self::LABELS[$type].': '.number_format($count).' 件中、不一致 '.number_format($bad[$type] ?? 0).' 件');
        }
        if ($bad) {
            $this->error('一致しない条件があります');

            return self::FAILURE;
        }
        $this->info('すべて一致しました。');

        return self::SUCCESS;
    }

    // 数値は誤差を許し、それ以外は型まで同じであること
    private function same(mixed $expect, mixed $got): bool
    {
        if ((is_int($expect) || is_float($expect)) && (is_int($got) || is_float($got))) {
            return abs($expect - $got) <= 1e-9 * max(1.0, abs($expect));
        }
        if (is_array($expect) && is_array($got)) {
            if (count($expect) !== count($got)) {
                return false;
            }
            foreach ($expect as $key => $value) {
                if (! array_key_exists($key, $got) || ! $this->same($value, $got[$key])) {
                    return false;
                }
            }

            return true;
        }

        return $expect === $got;
    }
}
