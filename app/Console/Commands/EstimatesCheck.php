<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

// 見積用DB(SunBwork本体とは別の接続)につながるかを確かめる。件数だけを表示し、金額や品名は出さない。
class EstimatesCheck extends Command
{
    protected $signature = 'estimates:check';

    protected $description = '見積用DBへの接続と件数の確認';

    public function handle(): int
    {
        try {
            $db = DB::connection('estimates');
            $estimates = $db->table('suna_est_estimates')->where('source', 'import')->count();
            $rows = $db->table('suna_est_price_obs')->count();
        } catch (Throwable $e) {
            // エラー文には接続先などが含まれるので、種類だけを出す
            $this->error('見積用DBを読めません('.class_basename($e).' / コード '.$e->getCode().')');

            return self::FAILURE;
        }

        $this->info('接続できました。');
        $this->line('  取り込んだ見積: '.number_format($estimates).' 件');
        $this->line('  引き当て用の表: '.number_format($rows).' 行');

        return self::SUCCESS;
    }
}
