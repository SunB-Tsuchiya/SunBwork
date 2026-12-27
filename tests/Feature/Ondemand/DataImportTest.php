<?php

namespace Tests\Feature\Ondemand;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandImport;
use App\Models\Ondemand\OndemandSheet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

/** 値はすべて架空 */
class DataImportTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Feature\Ondemand\Concerns\EnablesOndemand;

    protected function connectionsToTransact()
    {
        return [config('database.default'), ...array_filter([config('database.estimate_connection')])];
    }

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->company = Company::create(['name' => '架空会社', 'code' => 'TEST_DI', 'company_type' => 'sunbrain']);
        $this->user = $this->user('ondemand');
    }

    public function test_ファイルにある年だけを入れ替え_取り消せる(): void
    {
        $this->import([2025 => ['A-1', 'A-2'], 2026 => ['B-1']]);
        $this->assertSame(['A-1', 'A-2', 'B-1'], $this->orders());

        $preview = $this->actingAs($this->user)->post(route('ondemand.import.preview'), ['files' => [$this->workbook(2026, ['B-2', 'B-3'])]], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame([1, 2, 2, 1], [$preview->json('periods.0.currentOrders'), $preview->json('periods.0.orders'), $preview->json('periods.0.newOrders'), $preview->json('periods.0.missingOrders')]);
        $this->assertSame(['A-1', 'A-2', 'B-1'], $this->orders()); // 確認だけでは変わらない
        $this->actingAs($this->user)->postJson(route('ondemand.import.store'), ['token' => $preview->json('token')])->assertOk();
        $this->assertSame(['A-1', 'A-2', 'B-2', 'B-3'], $this->orders());
        $this->assertSame([], Storage::disk('local')->allFiles('ondemand_imports'));

        $this->actingAs($this->user)->post(route('ondemand.import.undo'))->assertRedirect();
        $this->assertSame(['A-1', 'A-2', 'B-1'], $this->orders());
        $this->actingAs($this->user)->get(route('ondemand.import.index'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Ondemand/Imports/Index', false)->where('canUndo', false)->has('years', 2));
    }

    public function test_確定した精算は通算データに入り_Excelを優先する(): void
    {
        $this->import([2026 => ['B-1']]);
        $sheet = OndemandSheet::create(['company_id' => $this->company->id, 'code' => '20261227-000000-abcd', 'meta' => '{}', 'model' => '{"plans":[{}],"active":0}']);
        $save = fn (string $order, string $date, bool $done) => $this->actingAs($this->user)->postJson(route('ondemand.api.settlement.save'), [
            'id' => $sheet->code,
            'data' => ['client' => '架空商事', 'title' => '架空冊子', 'order_number' => $order, 'plate_date' => $date, 'done' => $done, 'rows' => [
                ['category' => '架空分類', 'name' => '架空出力', 'size' => 'A4', 'qty' => '10', 'price' => '25', 'over' => ''],
                ['category' => '架空分類', 'name' => '取りやめ', 'qty' => '1', 'price' => '99', 'removed' => true],
            ]],
        ]);

        $save('', '2026-12-01', true)->assertStatus(422);
        $save('C-1', '2026-12-01', false)->assertOk()->assertJson(['history' => 'removed']);
        $this->assertSame(['B-1'], $this->orders());
        $save('C-1', '2026-12-01', true)->assertOk()->assertJson(['history' => 'added']);
        $line = OndemandHistoryLine::whereNotNull('settlement_id')->sole();
        $this->assertSame(['C-1', 2026, 250.0], [$line->order_number, (int) $line->source_year, (float) $line->line_amount]);

        // 取り込み直しても残り、同じ受注番号が Excel に入れば Excel のほうになる
        $this->import([2026 => ['B-1', 'B-2']]);
        $this->assertSame(['B-1', 'B-2', 'C-1'], $this->orders());
        $this->import([2026 => ['B-1', 'C-1']]);
        $this->assertSame(['B-1', 'C-1'], $this->orders());
        $this->assertSame(0, OndemandHistoryLine::query()->active($this->company->id)->whereNotNull('settlement_id')->count());
        $save('C-1', '2026-12-01', true)->assertOk()->assertJson(['history' => 'excel']);

        // 確定を取り消すと外れる
        $save('C-2', '2026-12-01', true)->assertJson(['history' => 'added']);
        $save('C-2', '2026-12-01', false)->assertJson(['history' => 'removed']);
        $this->assertSame(['B-1', 'C-1'], $this->orders());
    }

    public function test_閲覧の人や違う部署のファイルは取り込めない(): void
    {
        $this->actingAs($this->user)->post(route('ondemand.import.preview'), ['files' => [$this->workbook(2026, ['B-1'], '企画')]], ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame(0, OndemandImport::count());
        $this->actingAs($this->user('other'))->get(route('ondemand.import.index'))->assertForbidden();
    }

    public function test_月や複数月のファイルは_その期間だけを入れ替える(): void
    {
        $file = fn (string $name, array $orders, array $months) => $this->workbook(2026, $orders, 'ｵﾝﾃﾞﾏﾝﾄﾞ', $name, $months);
        $send = function (array $files) {
            $preview = $this->actingAs($this->user)->post(route('ondemand.import.preview'), ['files' => $files], ['Accept' => 'application/json']);
            if ($preview->status() === 200) {
                $this->actingAs($this->user)->postJson(route('ondemand.import.store'), ['token' => $preview->json('token')])->assertOk();
            }

            return $preview;
        };
        $send([$file('オンデマンド_2026年.xlsx', ['M1', 'M4', 'M8'], [1, 4, 8])])->assertOk();

        // 1か月分: 8月だけが入れ替わる
        $send([$file('オンデマンド_2026年08月.xlsx', ['N8'], [8])])->assertOk()->assertJsonPath('periods.0.label', '2026年8月')->assertJsonPath('periods.0.missingOrders', 1);
        $this->assertSame(['M1', 'M4', 'N8'], $this->orders());
        // 複数月と別の月を一緒に。別の月に移った受注(M1)は二重にならない
        $send([$file('オンデマンド_2026年04-06月.xlsx', ['M1', 'M5'], [4, 5]), $file('オンデマンド_2026年09月.xlsx', ['N9'], [9])])->assertOk();
        $this->assertSame(['M1', 'M5', 'N8', 'N9'], $this->orders());
        $this->assertSame(1, OndemandHistoryLine::query()->active($this->company->id)->where('order_number', 'M1')->count());

        // 決まりと違う名前・期間の外の行・重なる期間は取り込まない
        $send([$file('8月分.xlsx', ['X'], [8])])->assertStatus(422);
        $send([$file('オンデマンド_2026年07月.xlsx', ['X'], [8])])->assertStatus(422);
        $send([$file('オンデマンド_2026年07-08月.xlsx', ['X'], [7]), $file('オンデマンド_2026年08月.xlsx', ['Y'], [8])])->assertStatus(422);
        $this->assertSame(['M1', 'M5', 'N8', 'N9'], $this->orders());
    }

    /** 画面と同じ順で取り込む */
    private function import(array $years): void
    {
        $files = [];
        foreach ($years as $year => $orders) {
            $files[] = $this->workbook($year, $orders);
        }
        $token = $this->actingAs($this->user)->post(route('ondemand.import.preview'), ['files' => $files], ['Accept' => 'application/json'])->assertOk()->json('token');
        $this->actingAs($this->user)->postJson(route('ondemand.import.store'), ['token' => $token])->assertOk();
    }

    private function orders(): array
    {
        return OndemandHistoryLine::query()->active($this->company->id)->distinct()->orderBy('order_number')->pluck('order_number')->all();
    }

    private function workbook(int $year, array $orders, string $department = 'ｵﾝﾃﾞﾏﾝﾄﾞ', ?string $name = null, array $months = []): UploadedFile
    {
        $book = new Spreadsheet;
        $rows = [
            ["サン・ブレーン作業明細　{$year}年01月-12月 ({$department})　明細 ({$department})"],
            ['受注No', '得意先名', '品名', '部品名', '分類', '項目', '進行', '備考', '判型', '色数', '台数', '単価', '金額', '受注金額', 'SB下版日'],
        ];
        foreach ($orders as $i => $order) {
            $month = sprintf('%02d', $months[$i] ?? 2);
            $rows[] = [$order, '架空商事', '架空冊子', '', '架空分類', '架空項目', '', '', 'A4', 4, 100, 20, 2000, 2000, "{$year}/{$month}/01"];
        }
        $book->getActiveSheet()->fromArray($rows, null, 'A1');
        $path = tempnam(sys_get_temp_dir(), 'od').'.xlsx';
        (new Xlsx($book))->save($path);

        return new UploadedFile($path, $name ?? "オンデマンド_{$year}年.xlsx", null, null, true);
    }

    private function user(string $departmentCode): User
    {
        $department = Department::firstOrCreate(
            ['company_id' => $this->company->id, 'code' => $departmentCode],
            ['name' => $departmentCode === 'ondemand' ? 'オンデマンド' : $departmentCode]
        );

        return User::factory()->create(['company_id' => $this->company->id, 'department_id' => $department->id, 'user_role' => 'user']);
    }
}
