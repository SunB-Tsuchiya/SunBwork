<?php

namespace Tests\Feature\Ondemand;

use App\Models\Company;
use App\Models\Department;
use App\Models\Ondemand\OndemandHistoryLine;
use App\Models\Ondemand\OndemandImport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** 値はすべて架空 */
class SheetTest extends TestCase
{
    use RefreshDatabase;
    use \Tests\Feature\Ondemand\Concerns\EnablesOndemand;

    protected function connectionsToTransact()
    {
        return [config('database.default'), ...array_filter([config('database.estimate_connection')])];
    }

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
                'product_name' => '架空冊子', 'part_name' => $part, 'category' => '架空分類', 'item_name' => '架空項目</script>',
                'format_size' => 'A4', 'color_count' => 4, 'quantity' => 10, 'unit_price' => $price,
                'line_amount' => 10 * $price, 'order_amount' => 10 * $price, 'plate_date' => $date,
            ]);
        }
    }

    public function test_画面に分類が区分として入り_名前でタグは閉じない(): void
    {
        $user = $this->user($this->company, 'ondemand');

        $this->actingAs($user)->get(route('ondemand.dashboard'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Ondemand/Dashboard', false)->has('departments', 1));
        $html = $this->actingAs($user)->get(route('ondemand.sheet'))->assertOk()->getContent();
        $this->assertStringContainsString('"label":"架空分類"', $html);
        $this->assertStringNotContainsString('架空項目</script>', $html);
        $this->actingAs($user)->get(route('ondemand.script', 'chat.js'))->assertOk();
        $this->actingAs($user)->get(route('ondemand.script', 'interpret.js'))->assertOk();
    }

    public function test_単価は得意先を優先し_なければ全体から引く(): void
    {
        $row = ['category' => '架空分類', 'item_name' => '架空項目</script>', 'part_name' => '表紙', 'format_size' => 'A4', 'color_count' => 4];
        $user = $this->user($this->company, 'ondemand');

        $this->actingAs($user)->postJson(route('ondemand.api.prices'), ['client' => '架空商事', 'rows' => [$row]])
            ->assertOk()->assertJsonPath('0.price', 30)->assertJsonPath('0.source', 'client');
        $this->actingAs($user)->postJson(route('ondemand.api.prices'), ['rows' => [['part_name' => '本文'] + $row]])
            ->assertOk()->assertJsonPath('0.price', 45)->assertJsonPath('0.ignored_part', true);
        $this->actingAs($user)->postJson(route('ondemand.api.prices'), ['rows' => [['format_size' => 'B5'] + $row]])
            ->assertOk()->assertExactJson([null]);
        // 基準日より前の実績だけを使う
        $this->actingAs($user)->postJson(route('ondemand.api.basis'), ['as_of' => '2026-03-01', 'row' => ['part_name' => ''] + $row])
            ->assertOk()->assertJsonPath('price', 30)->assertJsonPath('count', 1);
    }

    public function test_似た仕事を探して_中身を取れる(): void
    {
        $user = $this->user($this->company, 'ondemand');

        $id = $this->actingAs($user)->getJson(route('ondemand.api.similar', ['client' => '架空商事', 'q' => '冊子', 'size' => 'A4']))
            ->assertOk()->assertJsonCount(1)->json('0.id');
        $this->actingAs($user)->getJson(route('ondemand.api.similar', ['client' => '知らない社']))->assertOk()->assertExactJson([]);
        $this->actingAs($user)->getJson(route('ondemand.api.past', $id))
            ->assertOk()->assertJsonPath('client', '架空商事')->assertJsonPath('lines.0.qty', '10');
        $this->actingAs($user)->getJson(route('ondemand.api.suggest', ['client' => '架空商事']))
            ->assertOk()->assertJsonPath('items.架空項目</script>', 1);
    }

    public function test_色数が違っても単価を引き_得意先は表記ゆれをまとめ_案件名が近い受注で数える(): void
    {
        $user = $this->user($this->company, 'ondemand');

        $this->actingAs($user)->postJson(route('ondemand.api.prices'), ['rows' => [
            ['category' => '架空分類', 'item_name' => '架空項目</script>', 'format_size' => 'A4', 'color_count' => 0],
        ]])->assertOk()->assertJsonPath('0.price', 45);
        $this->actingAs($user)->getJson(route('ondemand.api.suggest', ['client' => '架空商事', 'title' => '2027年 架空冊子']))
            ->assertOk()->assertJsonPath('categories.架空分類', 1)->assertJsonPath('basis', '案件名が近い過去1件の受注から出しています。');
        $this->actingAs($user)->getJson(route('ondemand.api.similar', ['client' => '架空商事', 'title' => '架空冊子']))
            ->assertOk()->assertJsonPath('0.match', true);
    }

    public function test_保存して開き_削除できる_別の会社には見えない(): void
    {
        $user = $this->user($this->company, 'ondemand');
        $body = ['id' => '', 'meta' => ['client' => '架空商事', 'title' => '架空冊子', 'total' => '100'], 'model' => ['plans' => [['memo' => '', 'freight' => (object) []]], 'active' => 0]];

        $id = $this->actingAs($user)->postJson(route('ondemand.api.save'), $body)->assertOk()->json('id');
        $this->actingAs($user)->postJson(route('ondemand.api.save'), ['id' => $id] + $body)->assertOk()->assertJsonPath('id', $id);
        $this->actingAs($user)->getJson(route('ondemand.api.saved'))->assertOk()->assertJsonCount(1)->assertJsonPath('0.title', '架空冊子');
        $this->assertStringContainsString('"freight":{}', $this->actingAs($user)->get(route('ondemand.api.saved.show', $id))->getContent());

        $other = Company::create(['name' => '別の架空会社', 'code' => 'TEST_OD2', 'company_type' => 'sunbrain']);
        $stranger = $this->user($other, 'ondemand');
        $this->actingAs($stranger)->getJson(route('ondemand.api.saved.show', $id))->assertNotFound();
        $this->actingAs($stranger)->postJson(route('ondemand.api.save'), ['id' => $id] + $body)->assertForbidden();
        $this->actingAs($this->user($this->company, 'prepress'))->get(route('ondemand.sheet'))->assertForbidden();

        $this->actingAs($user)->postJson(route('ondemand.api.delete'), ['id' => $id])->assertOk();
        $this->actingAs($user)->getJson(route('ondemand.api.saved'))->assertExactJson([]);
    }

    private function user(Company $company, string $module): User
    {
        $department = Department::create(['company_id' => $company->id, 'name' => '部署'.uniqid(), 'code' => uniqid(), 'module' => $module]);

        return User::factory()->create(['user_role' => 'user', 'company_id' => $company->id, 'department_id' => $department->id]);
    }
}
