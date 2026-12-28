<?php

namespace Tests\Feature\Ondemand;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandImport;
use App\Models\Ondemand\OndemandPriceSetting;
use App\Models\User;
use App\Services\Ondemand\PriceBook;
use App\Services\Ondemand\PriceMaster;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 値はすべて架空 */
class PaperPriceTest extends TestCase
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

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-27 12:00:00');
        $this->company = Company::create(['name' => '架空会社', 'code' => 'TEST_PP', 'company_type' => 'sunbrain']);
        $this->importId = OndemandImport::create([
            'company_id' => $this->company->id, 'year_from' => 2025, 'year_to' => 2026,
            'file_count' => 2, 'line_count' => 8, 'is_active' => true,
        ])->id;
        // 半年より前は10円が多く、直近は12円
        foreach (['架空用紙', '架空印刷'] as $category) {
            $this->line('2025-03-01', $category, 10);
            $this->line('2025-04-01', $category, 10);
            $this->line('2025-05-01', $category, 10);
            $this->line('2026-09-01', $category, 12);
        }
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_用紙だけは設定した期間の実績から引き_なければ前の単価と知らせる(): void
    {
        $price = fn (string $category) => app(PriceBook::class)->lookup($this->company->id, [['category' => $category, 'item_name' => $category.'の項目', 'format_size' => 'A4']])[0];

        $this->assertSame([12.0, false, 6], [$price('架空用紙')['price'], $price('架空用紙')['old'], $price('架空用紙')['paper_months']]);
        $this->assertSame([10.0, null], [$price('架空印刷')['price'], $price('架空印刷')['paper_months']]);

        CarbonImmutable::setTestNow('2027-05-01 12:00:00');
        $this->assertTrue($price('架空用紙')['old']);
    }

    public function test_期間はオンデマンドの人が変えられる(): void
    {
        $user = $this->user('ondemand');
        $this->actingAs($user)->post(route('ondemand.master.paper_months'), ['months' => 5])->assertSessionHasErrors('months');
        $this->actingAs($user)->post(route('ondemand.master.paper_months'), ['months' => 12])->assertRedirect();
        $this->assertSame(12, OndemandPriceSetting::paperMonths($this->company->id));

        $recent = app(PriceMaster::class)->recentPaper($this->company->id, 12, CarbonImmutable::today());
        $this->assertSame([['price' => 12.0, 'count' => 1]], array_values($recent));
        $this->actingAs($user)->get(route('ondemand.master.index'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('Ondemand/Prices/Index', false)->where('paperMonths', 12));
        $this->assertStringContainsString('"paperMonths":12', $this->actingAs($user)->get(route('ondemand.sheet'))->assertOk()->getContent());
    }

    private function line(string $date, string $category, int $price): void
    {
        $this->rowNumber++;
        OndemandHistoryLine::create([
            'import_id' => $this->importId, 'company_id' => $this->company->id, 'source_year' => (int) substr($date, 0, 4),
            'source_row_number' => $this->rowNumber, 'order_number' => 'D-'.$this->rowNumber, 'client_name' => '架空商事',
            'product_name' => '架空冊子', 'category' => $category, 'item_name' => $category.'の項目', 'format_size' => 'A4',
            'quantity' => 100, 'unit_price' => $price, 'line_amount' => 100 * $price, 'order_amount' => 100 * $price, 'plate_date' => $date,
        ]);
    }

    private function user(string $departmentCode): User
    {
        $department = Department::firstOrCreate(
            ['company_id' => $this->company->id, 'code' => $departmentCode],
            ['name' => 'オンデマンド']
        );

        return User::factory()->create(['company_id' => $this->company->id, 'department_id' => $department->id]);
    }
}
