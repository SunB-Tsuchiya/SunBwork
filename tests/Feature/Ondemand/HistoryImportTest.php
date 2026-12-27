<?php

namespace Tests\Feature\Ondemand;

use App\Models\Company;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandImport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** 値はすべて架空 */
class HistoryImportTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Feature\Ondemand\Concerns\EnablesOndemand;

    protected function connectionsToTransact()
    {
        return [config('database.default'), ...array_filter([config('database.estimate_connection')])];
    }

    private array $files = [];

    protected function tearDown(): void
    {
        array_map('unlink', $this->files);
        parent::tearDown();
    }

    public function test_applyがなければ書き込まない(): void
    {
        $company = $this->company();

        $this->artisan('ondemand:import', ['files' => [$this->workbook()], '--company' => $company->id])
            ->assertSuccessful();

        $this->assertSame(0, OndemandImport::count());
    }

    public function test_取り込むと入れ替わり_直前の1件だけ残る(): void
    {
        $company = $this->company();
        $args = ['files' => [$this->workbook()], '--company' => $company->id, '--apply' => true];

        foreach (range(1, 3) as $i) {
            $this->artisan('ondemand:import', $args)->assertSuccessful();
        }

        $this->assertSame(2, OndemandImport::count());
        $this->assertSame(2, OndemandHistoryLine::query()->active($company->id)->count());
        // 0円の行は残すが、参考単価には使わない
        $this->assertSame(1, OndemandHistoryLine::query()->active($company->id)->priceable()->count());
    }

    public function test_部署が違うファイルは取り込まない(): void
    {
        $company = $this->company();

        $this->artisan('ondemand:import', [
            'files' => [$this->workbook('企画')], '--company' => $company->id, '--apply' => true,
        ])->assertFailed();

        $this->assertSame(0, OndemandImport::count());
    }

    private function company(): Company
    {
        return Company::create(['name' => '架空会社', 'code' => 'TEST_OD', 'company_type' => 'sunbrain']);
    }

    private function workbook(string $department = 'ｵﾝﾃﾞﾏﾝﾄﾞ'): string
    {
        $book = new Spreadsheet;
        $book->getActiveSheet()->fromArray([
            ["サン・ブレーン作業明細　2026年01月-12月 ({$department})　明細 ({$department})"],
            ['受注No', '得意先名', '品名', '部品名', '分類', '項目', '進行', '備考', '判型', '色数', '台数', '単価', '金額', '受注金額', 'SB下版日'],
            ['D-1', '架空商事', '架空冊子', '表紙', '架空分類', '架空項目', '', '', 'A4', 4, 100, 20, 2000, 2000, '2026/02/01'],
            ['D-1', '架空商事', '架空冊子', '本文', '架空分類', '架空項目', '', '', 'A4', 1, 500, 2, 0, 0, '2026/02/01'],
        ], null, 'A1');

        $path = tempnam(sys_get_temp_dir(), 'od').'.xlsx';
        (new Xlsx($book))->save($path);
        $this->files[] = $path;

        return $path;
    }
}
