<?php

namespace Tests\Feature\Ondemand;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ondemand\OndemandEstimate;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** 値はすべて架空 */
class EstimateTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::create(['name' => '架空会社', 'code' => 'TEST_OD', 'company_type' => 'sunbrain']);
        $importId = OndemandImport::create([
            'company_id' => $this->company->id, 'year_from' => 2026, 'year_to' => 2026,
            'file_count' => 1, 'line_count' => 2, 'is_active' => true,
        ])->id;
        foreach ([['架空商事', '表紙', 30, '2026-02-01'], ['別の架空社', null, 45, '2026-05-01']] as $i => [$client, $part, $price, $date]) {
            OndemandHistoryLine::create([
                'import_id' => $importId, 'company_id' => $this->company->id, 'source_year' => 2026,
                'source_row_number' => 3 + $i, 'order_number' => "D-{$i}", 'client_name' => $client,
                'product_name' => '架空冊子', 'part_name' => $part, 'category' => '架空分類', 'item_name' => '架空項目',
                'format_size' => 'A4', 'color_count' => 4, 'quantity' => 10, 'unit_price' => $price,
                'line_amount' => 10 * $price, 'order_amount' => 10 * $price, 'plate_date' => $date,
            ]);
        }
    }

    public function test_単価は得意先を優先し_なければ全体から引く(): void
    {
        $row = ['category' => '架空分類', 'item_name' => '架空項目', 'part_name' => '表紙', 'format_size' => 'A4', 'color_count' => 4];
        $user = $this->user($this->company, 'ondemand');

        $this->actingAs($user)->postJson(route('ondemand.estimates.prices'), ['client_name' => '架空商事', 'rows' => [$row]])
            ->assertOk()->assertJsonPath('0.price', 30)->assertJsonPath('0.source', 'client');
        $this->actingAs($user)->postJson(route('ondemand.estimates.prices'), ['rows' => [['part_name' => '本文'] + $row]])
            ->assertOk()->assertJsonPath('0.price', 45)->assertJsonPath('0.ignored_part', true);
        $this->actingAs($user)->postJson(route('ondemand.estimates.prices'), ['rows' => [['format_size' => 'B5'] + $row]])
            ->assertOk()->assertExactJson([null]);
    }

    public function test_保存すると合計はサーバーで計算し_開いて印刷できる(): void
    {
        $user = $this->user($this->company, 'ondemand');

        $this->actingAs($user)->post(route('ondemand.estimates.store'), [
            'estimate_date' => '2026-12-26', 'client_name' => '架空商事', 'product_name' => '架空冊子', 'adjustment' => -5,
            'lines' => [
                ['item_name' => '架空項目', 'quantity' => 3, 'unit_price' => 33.5, 'manual' => true],
                ['item_name' => '一式', 'amount_override' => 1000, 'manual' => false],
            ],
        ])->assertRedirect();

        $estimate = OndemandEstimate::firstOrFail();
        $this->assertSame([1101, 1096, 110], [(int) $estimate->subtotal, (int) $estimate->total, (int) $estimate->tax]);

        $this->actingAs($user)->get(route('ondemand.estimates.edit', $estimate->id))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Ondemand/Estimates/Sheet', false)->has('estimate.lines', 2));
        $this->actingAs($user)->get(route('ondemand.estimates.print', $estimate->id))->assertOk()->assertSee('御見積書')->assertSee('1,206');
        $this->actingAs($user)->get(route('ondemand.estimates.index'))->assertOk();
    }

    public function test_他社の見積と他部署は使えない(): void
    {
        $other = Company::create(['name' => '別の会社', 'code' => 'TEST_OD2', 'company_type' => 'sunbrain']);
        $estimate = OndemandEstimate::create(['company_id' => $this->company->id, 'estimate_date' => '2026-12-26']);

        $this->actingAs($this->user($other, 'ondemand'))->get(route('ondemand.estimates.edit', $estimate->id))->assertNotFound();
        $this->actingAs($this->user($other, 'ondemand'))->delete(route('ondemand.estimates.destroy', $estimate->id))->assertNotFound();
        $this->actingAs($this->user($this->company, 'prepress'))->get(route('ondemand.dashboard'))->assertForbidden();
    }

    private function user(Company $company, string $module): User
    {
        $department = Department::create([
            'company_id' => $company->id, 'name' => '部署'.uniqid(), 'code' => uniqid(), 'module' => $module,
        ]);

        return User::factory()->create(['user_role' => 'user', 'company_id' => $company->id, 'department_id' => $department->id]);
    }
}
