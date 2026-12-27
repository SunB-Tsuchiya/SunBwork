<?php

namespace Tests\Feature\Ondemand;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandImport;
use App\Models\Ondemand\OndemandPriceMaster;
use App\Models\Ondemand\OndemandSettlement;
use App\Models\Ondemand\OndemandViewer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** 値はすべて架空 */
class PriceMasterTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Feature\Ondemand\Concerns\EnablesOndemand;

    protected function connectionsToTransact()
    {
        return [config('database.default'), ...array_filter([config('database.estimate_connection')])];
    }

    private Company $company;

    private int $importId;

    private int $rowNumber = 0;

    private const WORK = ['category' => '架空分類', 'item_name' => '架空出力', 'format_size' => 'A4'];

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-27 12:00:00');
        $this->company = Company::create(['name' => '架空会社', 'code' => 'TEST_PM', 'company_type' => 'sunbrain']);
        $this->importId = OndemandImport::create([
            'company_id' => $this->company->id, 'year_from' => 2025, 'year_to' => 2026,
            'file_count' => 1, 'line_count' => 20, 'is_active' => true,
        ])->id;
        // 全体は 20、部数が多いと 10、特別な得意先は 15
        foreach (range(1, 6) as $i) {
            $this->line('一般商事', 5, 20);
        }
        foreach (range(1, 3) as $i) {
            $this->line('一般商事', 800, 10);
            $this->line('特別商会', 5, 15);
        }
        // 毎回違う単価の項目
        foreach ([1, 2, 3, 4, 5] as $price) {
            $this->line('一般商事', 1, $price * 100, '架空加工');
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_下書きを作り_確認済みだけを見積に使う(): void
    {
        $user = $this->user('ondemand');
        $this->actingAs($user)->post(route('ondemand.master.draft'))->assertRedirect();
        $this->actingAs($user)->post(route('ondemand.master.draft'))->assertRedirect();
        $this->assertSame(2, OndemandPriceMaster::count());
        $master = OndemandPriceMaster::where('item_name', '架空出力')->sole();
        $this->assertSame(['unchecked', 'high', 12], [$master->status, $master->steady, $master->line_count]);
        $this->assertSame(['free', 'low'], array_values(OndemandPriceMaster::where('item_name', '架空加工')->sole()->only('status', 'steady')));

        $ask = fn (string $client, string $qty) => $this->actingAs($user)->postJson(route('ondemand.api.prices'), ['client' => $client, 'rows' => [self::WORK + ['quantity' => $qty]]])->assertOk();
        $ask('一般商事', '5')->assertJsonMissingPath('0.master');
        $this->actingAs($user)->post(route('ondemand.master.status'), ['ids' => [$master->id], 'status' => 'confirmed'])->assertRedirect();
        $ask('一般商事', '5')->assertJsonPath('0.master.price', 20);
        $ask('一般商事', '900')->assertJsonPath('0.master.price', 10)->assertJsonPath('0.master.banded', true);
        $ask('特別商会', '5')->assertJsonPath('0.master.price', 15)->assertJsonPath('0.master.client', true);
    }

    public function test_値上げは開始日から効き_確認してから反映する(): void
    {
        $user = $this->user('ondemand');
        $this->actingAs($user)->post(route('ondemand.master.draft'));
        $master = OndemandPriceMaster::where('item_name', '架空出力')->sole();
        $master->update(['status' => 'confirmed']);
        $body = ['ids' => [$master->id], 'rate' => 10, 'unit' => 5, 'rounding' => 'ceil', 'from' => '2027-04-01'];

        $this->actingAs($user)->postJson(route('ondemand.master.raise'), $body + ['apply' => false])->assertOk()->assertJsonCount(3, 'changes');
        $this->assertSame(3, $master->entries()->count());
        $this->actingAs($user)->postJson(route('ondemand.master.raise'), $body + ['apply' => true])->assertOk()->assertJson(['applied' => 3]);

        $price = fn (string $asOf) => $this->actingAs($user)->postJson(route('ondemand.api.basis'), ['as_of' => $asOf, 'row' => self::WORK + ['quantity' => '5']])->json('master.price');
        $this->assertEquals(20, $price('2027-03-31'));
        $this->assertEquals(25, $price('2027-04-01')); // 22 を5円単位で切り上げ
    }

    public function test_精算とのずれを出し_閲覧の人は使えない(): void
    {
        $user = $this->user('ondemand');
        $this->actingAs($user)->post(route('ondemand.master.draft'));
        $master = OndemandPriceMaster::where('item_name', '架空出力')->sole();
        $master->update(['status' => 'confirmed']);
        $sheet = \App\Models\Ondemand\OndemandSheet::create(['company_id' => $this->company->id, 'code' => '20261227-000000-abcd', 'meta' => '{}', 'model' => '{}']);
        OndemandSettlement::create(['company_id' => $this->company->id, 'sheet_id' => $sheet->id, 'user_id' => $user->id, 'confirmed' => true,
            'data' => json_encode(['client' => '一般商事', 'rows' => [['category' => '架空分類', 'name' => '架空出力', 'size' => 'A4', 'qty' => '5', 'price' => '18']]])]);

        $this->actingAs($user)->get(route('ondemand.master.index'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->component('Ondemand/Prices/Index', false)->has('items', 2)
                ->where('items', fn ($items) => collect($items)->firstWhere('item', '架空出力')['mismatchCount'] === 1));

        $viewer = $this->user('other');
        OndemandViewer::create(['company_id' => $this->company->id, 'user_id' => $viewer->id]);
        $this->actingAs($viewer)->get(route('ondemand.master.index'))->assertForbidden();
        $this->actingAs($viewer)->post(route('ondemand.master.draft'))->assertForbidden();
        $this->actingAs($viewer)->post(route('ondemand.master.status'), ['ids' => [$master->id], 'status' => 'free'])->assertForbidden();
    }

    public function test_一覧は見積の選択欄と同じ順で_その他は最後(): void
    {
        // 区分のない項目は、行数が多くても「その他」として最後
        foreach (range(1, 30) as $i) {
            $this->line('一般商事', 1, 5, '架空雑費', '');
        }
        $user = $this->user('ondemand');
        $this->actingAs($user)->post(route('ondemand.master.draft'));

        $this->actingAs($user)->get(route('ondemand.master.index'))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('items', fn ($items) => collect($items)->pluck('item')->all() === ['架空出力', '架空加工', '架空雑費']
                && collect($items)->pluck('category')->all() === ['架空分類', '架空分類', 'その他']));
    }

    private function line(string $client, int $quantity, int $price, string $item = '架空出力', string $category = '架空分類'): void
    {
        $this->rowNumber++;
        OndemandHistoryLine::create([
            'import_id' => $this->importId, 'company_id' => $this->company->id, 'source_year' => 2026,
            'source_row_number' => $this->rowNumber, 'order_number' => 'D-'.$this->rowNumber, 'client_name' => $client,
            'product_name' => '架空冊子', 'category' => $category, 'item_name' => $item, 'format_size' => 'A4',
            'quantity' => $quantity, 'unit_price' => $price, 'line_amount' => $quantity * $price, 'order_amount' => $quantity * $price,
            'plate_date' => '2026-06-01',
        ]);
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
