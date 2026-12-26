<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\Ondemand\HistoryImporter;
use App\Services\SalesAnalysis\Exceptions\SalesWorkbookException;
use Illuminate\Console\Command;
use Throwable;

/** 画面には件数だけを出す */
class OndemandImportHistory extends Command
{
    protected $signature = 'ondemand:import {files* : 作業明細の xlsx（年ごと）}
        {--company= : 会社ID}
        {--apply : 実際に取り込む（省略すると件数の確認だけ）}';

    protected $description = 'オンデマンドの過去の作業明細を取り込む';

    public function handle(HistoryImporter $importer): int
    {
        ini_set('memory_limit', '1024M');

        $company = Company::find((int) $this->option('company'));
        if (! $company || $company->company_type !== 'sunbrain') {
            $this->error('--company に、サン・ブレーン（company_type: sunbrain）の会社IDを指定してください。');

            return self::FAILURE;
        }

        try {
            $books = $importer->read($this->argument('files'));
        } catch (SalesWorkbookException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($books as $year => $rows) {
            $this->line("{$year}年: ".count($rows).'行');
        }

        if (! $this->option('apply')) {
            $this->info('確認のみです。取り込むには --apply を付けてください。');

            return self::SUCCESS;
        }

        try {
            $import = $importer->replace($company->id, $books);
        } catch (Throwable $e) {
            // DB のエラー文には行の値が入るため、表示しない
            $this->error('取り込みに失敗しました。データは変わっていません（'.class_basename($e).' / コード '.$e->getCode().'）。');

            return self::FAILURE;
        }

        $this->info("取り込みました: {$import->line_count}行");

        return self::SUCCESS;
    }
}
