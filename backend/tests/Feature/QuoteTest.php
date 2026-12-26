<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\DataScope;
use App\Enums\OpportunityStatus;
use App\Enums\QuoteStatus;
use App\Models\Customer;
use App\Models\Opportunity;
use App\Models\OpportunityStage;
use App\Models\Quote;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QuoteTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'customers.view', 'customers.create', 'customers.update', 'customers.status', 'customers.assign',
        'contacts.view', 'contacts.create', 'contacts.update', 'contacts.delete',
        'opportunities.view', 'opportunities.create', 'opportunities.update', 'opportunities.stage',
        'opportunity-stages.view', 'opportunity-stages.manage',
        'quotes.view', 'quotes.create', 'quotes.update', 'quotes.status',
    ];

    /**
     * @return array<string, mixed>
     */
    private function makeFixture(): array
    {
        $tenant = $this->makeTenant('t1');
        $sales = $this->makeDepartment($tenant, 'SALES');

        $manager = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售经理', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfAndSubordinates,
        ]);
        $salesA = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售A', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $salesB = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售B', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);

        OpportunityStage::query()->create([
            'tenant_id' => $tenant->id,
            'code' => 'initial',
            'name' => '初步接洽',
            'sort' => 0,
            'is_won' => false,
            'is_lost' => false,
            'status' => 'active',
        ]);

        return compact('tenant', 'sales', 'manager', 'salesA', 'salesB');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeCustomer(Tenant $tenant, array $attributes = []): Customer
    {
        return Customer::query()->create(array_merge([
            'tenant_id' => $tenant->id,
            'customer_no' => 'KH-'.uniqid(),
            'name' => '客户 '.uniqid(),
            'customer_type' => CustomerType::Company,
            'status' => CustomerStatus::Active,
            'level' => 'normal',
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeOpportunity(Tenant $tenant, Customer $customer, array $attributes = []): Opportunity
    {
        return Opportunity::query()->create(array_merge([
            'tenant_id' => $tenant->id,
            'opportunity_no' => 'SJ-'.uniqid(),
            'customer_id' => $customer->id,
            'name' => '商机 '.uniqid(),
            'service_type' => 'trademark',
            'amount' => 10000,
            'probability' => 30,
            'stage' => 'initial',
            'owner_user_id' => $this->makeUser($tenant)->id,
            'status' => OpportunityStatus::Open,
        ], $attributes));
    }

    /**
     * @return array<string, mixed>
     */
    private function quotePayload(int $customerId, ?int $opportunityId = null): array
    {
        return [
            'customer_id' => $customerId,
            'opportunity_id' => $opportunityId,
            'quote_date' => '2026-12-26',
            'valid_until' => '2027-01-26',
            'discount_amount' => 100,
            'remark' => '首次报价',
            'items' => [
                ['item_name' => '商标注册官费', 'quantity' => 2, 'unit_price' => 1000, 'discount' => 100],
                ['item_name' => '代理服务费', 'quantity' => 1, 'unit_price' => 3000, 'discount' => 0],
            ],
        ];
    }

    public function test_quote_create_calculates_amounts_and_generates_number(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $opportunity = $this->makeOpportunity($f['tenant'], $customer, [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);

        $payload = $this->quotePayload($customer->id, $opportunity->id);
        // 前端伪造合计应被忽略
        $payload['subtotal'] = 999999;
        $payload['total_amount'] = 1;

        $created = $this->postJson('/api/v1/quotes', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.subtotal', '4900.00')
            ->assertJsonPath('data.discount_amount', '100.00')
            ->assertJsonPath('data.total_amount', '4800.00')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.items.0.amount', '1900.00')
            ->assertJsonPath('data.items.1.amount', '3000.00')
            ->assertJsonPath('data.creator.name', '销售A')
            ->assertJsonPath('data.opportunity.id', $opportunity->id);

        $this->assertMatchesRegularExpression('/^BJ-\d{4}-0001$/', $created->json('data.quote_no'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'quote.created', 'subject_id' => $created->json('data.id')]);

        $second = $this->postJson('/api/v1/quotes', $this->quotePayload($customer->id))
            ->assertStatus(201);
        $this->assertMatchesRegularExpression('/^BJ-\d{4}-0002$/', $second->json('data.quote_no'));

        // 无明细
        $invalid = $this->quotePayload($customer->id);
        $invalid['items'] = [];
        $this->postJson('/api/v1/quotes', $invalid)
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        // 整单折扣超过明细合计
        $invalid = $this->quotePayload($customer->id);
        $invalid['discount_amount'] = 999999;
        $this->postJson('/api/v1/quotes', $invalid)
            ->assertStatus(422)
            ->assertJsonPath('code', 'QUOTE_DISCOUNT_EXCEEDED');

        // 明细折扣超过数量×单价
        $invalid = $this->quotePayload($customer->id);
        $invalid['items'] = [
            ['item_name' => '异常明细', 'quantity' => 1, 'unit_price' => 100, 'discount' => 200],
        ];
        $this->postJson('/api/v1/quotes', $invalid)
            ->assertStatus(422)
            ->assertJsonPath('code', 'QUOTE_ITEM_AMOUNT_INVALID');

        // 商机不属于客户
        $otherCustomer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $this->postJson('/api/v1/quotes', $this->quotePayload($otherCustomer->id, $opportunity->id))
            ->assertStatus(422)
            ->assertJsonPath('code', 'OPPORTUNITY_CUSTOMER_MISMATCH');

        // 有效期早于报价日期
        $invalid = $this->quotePayload($customer->id);
        $invalid['valid_until'] = '2026-12-01';
        $this->postJson('/api/v1/quotes', $invalid)
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_quote_update_only_draft_and_recalculates(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $quote = $this->postJson('/api/v1/quotes', $this->quotePayload($customer->id))
            ->assertStatus(201)->json('data');

        $this->putJson("/api/v1/quotes/{$quote['id']}", [
            'customer_id' => $customer->id,
            'quote_date' => '2026-12-27',
            'valid_until' => '2027-02-27',
            'discount_amount' => 200,
            'remark' => '调整报价',
            'items' => [
                ['item_name' => '专利申请费', 'quantity' => 3, 'unit_price' => 2000, 'discount' => 300],
                ['item_name' => '年费监控', 'quantity' => 1, 'unit_price' => 500, 'discount' => 0],
            ],
        ])->assertOk()
            ->assertJsonPath('data.subtotal', '6200.00')
            ->assertJsonPath('data.discount_amount', '200.00')
            ->assertJsonPath('data.total_amount', '6000.00')
            ->assertJsonPath('data.items.0.item_name', '专利申请费')
            ->assertJsonPath('data.items.1.item_name', '年费监控');

        $this->assertDatabaseCount('quote_items', 2);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quote.updated', 'subject_id' => $quote['id']]);

        $this->patchJson("/api/v1/quotes/{$quote['id']}/status", ['status' => 'sent'])->assertOk();

        $this->putJson("/api/v1/quotes/{$quote['id']}", $this->quotePayload($customer->id))
            ->assertStatus(422)
            ->assertJsonPath('code', 'QUOTE_NOT_EDITABLE');
    }

    public function test_quote_status_transitions_and_permission(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $quote = $this->postJson('/api/v1/quotes', $this->quotePayload($customer->id))
            ->assertStatus(201)->json('data');
        $id = $quote['id'];

        // 草稿不能直接接受
        $this->patchJson("/api/v1/quotes/{$id}/status", ['status' => 'accepted'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'QUOTE_STATUS_INVALID');

        $this->patchJson("/api/v1/quotes/{$id}/status", ['status' => 'sent'])
            ->assertOk()->assertJsonPath('data.status', 'sent');

        $this->patchJson("/api/v1/quotes/{$id}/status", ['status' => 'accepted'])
            ->assertOk()->assertJsonPath('data.status', 'accepted');

        // 终态不能再变更
        $this->patchJson("/api/v1/quotes/{$id}/status", ['status' => 'rejected'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'QUOTE_STATUS_INVALID');

        $this->assertDatabaseHas('audit_logs', ['action' => 'quote.status_changed', 'subject_id' => $id]);

        // 已发送 -> 过期 / 拒绝
        $quote2 = $this->postJson('/api/v1/quotes', $this->quotePayload($customer->id))
            ->assertStatus(201)->json('data');
        $this->patchJson("/api/v1/quotes/{$quote2['id']}/status", ['status' => 'sent'])->assertOk();
        $this->patchJson("/api/v1/quotes/{$quote2['id']}/status", ['status' => 'expired'])
            ->assertOk()->assertJsonPath('data.status', 'expired');

        $quote3 = $this->postJson('/api/v1/quotes', $this->quotePayload($customer->id))
            ->assertStatus(201)->json('data');
        $this->patchJson("/api/v1/quotes/{$quote3['id']}/status", ['status' => 'sent'])->assertOk();
        $this->patchJson("/api/v1/quotes/{$quote3['id']}/status", ['status' => 'rejected'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');

        $noStatus = $this->makeUserWithPermissions($f['tenant'], ['quotes.view'], [
            'name' => '只读报价', 'department_id' => $f['sales']->id, 'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($noStatus);
        $this->getJson('/api/v1/quotes')->assertOk();
        $this->patchJson("/api/v1/quotes/{$id}/status", ['status' => 'sent'])->assertStatus(403);

        $noPermission = $this->makeUser($f['tenant'], ['name' => '无权限员工']);
        $this->actingAsUser($noPermission);
        $this->getJson('/api/v1/quotes')->assertStatus(403);
    }

    public function test_quote_data_scope_and_tenant_isolation(): void
    {
        $f = $this->makeFixture();
        $customerA = $this->makeCustomer($f['tenant'], [
            'name' => '客户A', 'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $customerB = $this->makeCustomer($f['tenant'], [
            'name' => '客户B', 'owner_user_id' => $f['salesB']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $quoteA = $this->postJson('/api/v1/quotes', $this->quotePayload($customerA->id))
            ->assertStatus(201)->json('data');

        $this->actingAsUser($f['salesB']);
        $quoteB = $this->postJson('/api/v1/quotes', $this->quotePayload($customerB->id))
            ->assertStatus(201)->json('data');

        $this->actingAsUser($f['salesA']);
        $this->getJson('/api/v1/quotes')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $quoteA['id']);

        $this->getJson("/api/v1/quotes/{$quoteB['id']}")->assertStatus(403);
        $this->putJson("/api/v1/quotes/{$quoteB['id']}", $this->quotePayload($customerB->id))->assertStatus(403);
        $this->patchJson("/api/v1/quotes/{$quoteB['id']}/status", ['status' => 'sent'])->assertStatus(403);

        $this->actingAsUser($f['manager']);
        $this->getJson('/api/v1/quotes')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // 跨租户 404
        $otherTenant = $this->makeTenant('t2');
        $otherCustomer = $this->makeCustomer($otherTenant, ['name' => '其他租户客户']);
        $otherQuote = Quote::query()->create([
            'tenant_id' => $otherTenant->id,
            'quote_no' => 'BJ-'.uniqid(),
            'customer_id' => $otherCustomer->id,
            'quote_date' => '2026-12-26',
            'subtotal' => 100,
            'discount_amount' => 0,
            'total_amount' => 100,
            'status' => QuoteStatus::Draft,
        ]);

        $this->actingAsUser($f['salesA']);
        $this->getJson("/api/v1/quotes/{$otherQuote->id}")->assertStatus(404);
        $this->patchJson("/api/v1/quotes/{$otherQuote->id}/status", ['status' => 'sent'])->assertStatus(404);
    }
}
