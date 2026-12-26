<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\DataScope;
use App\Enums\OrderStatus;
use App\Models\Contract;
use App\Models\ContractItem;
use App\Models\Customer;
use App\Models\IpCase;
use App\Models\Order;
use App\Models\ServiceItem;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrderTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'customers.view',
        'service-items.view',
        'contracts.view', 'contracts.create', 'contracts.update', 'contracts.status', 'contracts.attachments',
        'orders.view', 'orders.create', 'orders.update', 'orders.status', 'orders.generate_cases',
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

        $serviceItem = ServiceItem::query()->create([
            'tenant_id' => $tenant->id,
            'code' => 'TM-REG',
            'name' => '商标注册',
            'category' => 'trademark',
            'default_price' => 800,
            'status' => 'active',
        ]);

        return compact('tenant', 'sales', 'manager', 'salesA', 'salesB', 'serviceItem');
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

    private function makeContract(Tenant $tenant, Customer $customer, int $ownerId, int $departmentId, ContractStatus $status): Contract
    {
        $contract = Contract::query()->create([
            'tenant_id' => $tenant->id,
            'contract_no' => 'HT-'.uniqid(),
            'customer_id' => $customer->id,
            'name' => '商标代理服务合同',
            'sign_date' => '2026-12-26',
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'total_amount' => 1900,
            'status' => $status,
            'owner_user_id' => $ownerId,
            'department_id' => $departmentId,
        ]);

        ContractItem::query()->create([
            'tenant_id' => $tenant->id,
            'contract_id' => $contract->id,
            'service_item_id' => ServiceItem::query()->where('tenant_id', $tenant->id)->value('id'),
            'item_name' => '商标注册',
            'quantity' => 2,
            'unit_price' => 800,
            'amount' => 1600,
            'description' => '含官费与代理费',
        ]);

        ContractItem::query()->create([
            'tenant_id' => $tenant->id,
            'contract_id' => $contract->id,
            'service_item_id' => null,
            'item_name' => '商标查询',
            'quantity' => 1,
            'unit_price' => 300,
            'amount' => 300,
            'description' => null,
        ]);

        return $contract;
    }

    /**
     * @return array<string, mixed>
     */
    private function manualOrderPayload(int $customerId, ?int $serviceItemId = null): array
    {
        return [
            'customer_id' => $customerId,
            'order_date' => '2026-12-26',
            'remark' => '手动订单',
            'items' => [
                [
                    'service_item_id' => $serviceItemId,
                    'item_name' => '商标注册',
                    'quantity' => 3,
                    'unit_price' => 800,
                    'service_category' => 'trademark',
                    'delivery_note' => '首次申请',
                ],
                [
                    'item_name' => '版权登记',
                    'quantity' => 1,
                    'unit_price' => 1200,
                    'service_category' => 'copyright',
                    'delivery_note' => null,
                ],
            ],
        ];
    }

    public function test_order_from_signed_contract_and_manual_creation(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $signed = $this->makeContract($f['tenant'], $customer, $f['salesA']->id, $f['sales']->id, ContractStatus::Signed);
        $draft = $this->makeContract($f['tenant'], $customer, $f['salesA']->id, $f['sales']->id, ContractStatus::Draft);

        $this->actingAsUser($f['salesA']);

        // 未签署合同不能生成订单
        $this->postJson('/api/v1/orders', [
            'contract_id' => $draft->id,
            'order_date' => '2026-12-26',
        ])->assertStatus(422)->assertJsonPath('code', 'CONTRACT_NOT_SIGNED');

        // 由合同创建订单，明细与金额由后端带出
        $fromContract = $this->postJson('/api/v1/orders', [
            'contract_id' => $signed->id,
            'order_date' => '2026-12-26',
            'total_amount' => 1,
            'received_amount' => 999,
        ])->assertStatus(201)
            ->assertJsonPath('data.contract.id', $signed->id)
            ->assertJsonPath('data.customer_id', $customer->id)
            ->assertJsonPath('data.total_amount', '1900.00')
            ->assertJsonPath('data.received_amount', '0.00')
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.items.0.item_name', '商标注册')
            ->assertJsonPath('data.items.0.amount', '1600.00')
            ->assertJsonPath('data.items.0.service_category', 'trademark')
            ->assertJsonPath('data.items.1.service_category', 'other')
            ->assertJsonPath('data.owner.name', '销售A');

        $this->assertMatchesRegularExpression('/^DD-\d{4}-0001$/', $fromContract->json('data.order_no'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.created', 'subject_id' => $fromContract->json('data.id')]);

        // 手动创建订单
        $manual = $this->postJson('/api/v1/orders', $this->manualOrderPayload($customer->id, $f['serviceItem']->id))
            ->assertStatus(201)
            ->assertJsonPath('data.contract_id', null)
            ->assertJsonPath('data.total_amount', '3600.00')
            ->assertJsonPath('data.items.0.amount', '2400.00')
            ->assertJsonPath('data.items.1.service_category', 'copyright');

        $this->assertMatchesRegularExpression('/^DD-\d{4}-0002$/', $manual->json('data.order_no'));

        // 合同不属于所选客户
        $otherCustomer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $this->postJson('/api/v1/orders', [
            'contract_id' => $signed->id,
            'customer_id' => $otherCustomer->id,
            'order_date' => '2026-12-26',
        ])->assertStatus(422)->assertJsonPath('code', 'CONTRACT_CUSTOMER_MISMATCH');

        // 手动订单缺少明细
        $invalid = $this->manualOrderPayload($customer->id);
        $invalid['items'] = [];
        $this->postJson('/api/v1/orders', $invalid)
            ->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_order_update_and_status_transitions(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $signed = $this->makeContract($f['tenant'], $customer, $f['salesA']->id, $f['sales']->id, ContractStatus::Signed);

        $this->actingAsUser($f['salesA']);

        $manual = $this->postJson('/api/v1/orders', $this->manualOrderPayload($customer->id))
            ->assertStatus(201)->json('data');
        $id = $manual['id'];

        // 待处理手动订单可编辑，金额重新计算
        $this->putJson("/api/v1/orders/{$id}", [
            'customer_id' => $customer->id,
            'order_date' => '2026-12-27',
            'remark' => '调整订单',
            'items' => [
                ['item_name' => '专利年费', 'quantity' => 2, 'unit_price' => 500, 'service_category' => 'patent'],
            ],
        ])->assertOk()
            ->assertJsonPath('data.order_date', '2026-12-27')
            ->assertJsonPath('data.total_amount', '1000.00')
            ->assertJsonPath('data.items.0.item_name', '专利年费');

        $this->assertDatabaseHas('audit_logs', ['action' => 'order.updated', 'subject_id' => $id]);

        // 由合同生成的订单不可编辑
        $fromContract = $this->postJson('/api/v1/orders', [
            'contract_id' => $signed->id,
            'order_date' => '2026-12-26',
        ])->assertStatus(201)->json('data');

        $this->putJson("/api/v1/orders/{$fromContract['id']}", $this->manualOrderPayload($customer->id))
            ->assertStatus(422)->assertJsonPath('code', 'ORDER_NOT_EDITABLE');

        // 状态流转：pending -> in_progress -> completed
        $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'completed'])
            ->assertStatus(422)->assertJsonPath('code', 'ORDER_STATUS_INVALID');

        $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'in_progress'])
            ->assertOk()->assertJsonPath('data.status', 'in_progress');

        $this->putJson("/api/v1/orders/{$id}", $this->manualOrderPayload($customer->id))
            ->assertStatus(422)->assertJsonPath('code', 'ORDER_NOT_EDITABLE');

        $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'completed'])
            ->assertOk()->assertJsonPath('data.status', 'completed');

        $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'cancelled'])
            ->assertStatus(422)->assertJsonPath('code', 'ORDER_STATUS_INVALID');

        $this->assertDatabaseHas('audit_logs', ['action' => 'order.status_changed', 'subject_id' => $id]);

        // 待处理订单可取消
        $cancelled = $this->postJson('/api/v1/orders', $this->manualOrderPayload($customer->id))
            ->assertStatus(201)->json('data');
        $this->patchJson("/api/v1/orders/{$cancelled['id']}/status", ['status' => 'cancelled'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');

        // 权限校验
        $viewer = $this->makeUserWithPermissions($f['tenant'], ['orders.view'], [
            'department_id' => $f['sales']->id, 'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($viewer);
        $this->getJson('/api/v1/orders')->assertOk();
        $this->patchJson("/api/v1/orders/{$id}/status", ['status' => 'cancelled'])->assertStatus(403);
        $this->postJson("/api/v1/orders/{$id}/generate-cases")->assertStatus(403);

        $noPermission = $this->makeUser($f['tenant'], ['name' => '无权限员工']);
        $this->actingAsUser($noPermission);
        $this->getJson('/api/v1/orders')->assertStatus(403);
    }

    public function test_order_generate_cases_is_idempotent_and_audited(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'name' => '案件客户', 'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $order = $this->postJson('/api/v1/orders', $this->manualOrderPayload($customer->id, $f['serviceItem']->id))
            ->assertStatus(201)->json('data');

        $result = $this->postJson("/api/v1/orders/{$order['id']}/generate-cases")
            ->assertOk()
            ->assertJsonPath('data.generated_count', 2)
            ->assertJsonPath('data.skipped_count', 0)
            ->assertJsonPath('data.cases.0.case_type', 'trademark')
            ->assertJsonPath('data.cases.0.status', 'draft')
            ->assertJsonPath('data.cases.1.case_type', 'copyright');

        $this->assertMatchesRegularExpression('/^AJ-\d{4}-0001$/', $result->json('data.cases.0.case_no'));
        $this->assertMatchesRegularExpression('/^AJ-\d{4}-0002$/', $result->json('data.cases.1.case_no'));

        $this->assertDatabaseCount('ip_cases', 2);
        $this->assertDatabaseHas('ip_cases', [
            'order_id' => $order['id'],
            'customer_id' => $customer->id,
            'case_type' => 'trademark',
            'case_name' => '案件客户-商标注册',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'order.cases_generated', 'subject_id' => $order['id']]);

        // 重复生成幂等：不产生重复案件
        $this->postJson("/api/v1/orders/{$order['id']}/generate-cases")
            ->assertOk()
            ->assertJsonPath('data.generated_count', 0)
            ->assertJsonPath('data.skipped_count', 2);

        $this->assertDatabaseCount('ip_cases', 2);

        // 订单详情展示明细与已生成案件
        $this->getJson("/api/v1/orders/{$order['id']}")
            ->assertOk()
            ->assertJsonPath('data.items.0.cases_count', 1)
            ->assertJsonPath('data.cases.0.order_item_id', $order['items'][0]['id'])
            ->assertJsonCount(2, 'data.cases');

        // 已取消订单不能生成案件
        $cancelledOrder = $this->postJson('/api/v1/orders', $this->manualOrderPayload($customer->id))
            ->assertStatus(201)->json('data');
        $this->patchJson("/api/v1/orders/{$cancelledOrder['id']}/status", ['status' => 'cancelled'])->assertOk();
        $this->postJson("/api/v1/orders/{$cancelledOrder['id']}/generate-cases")
            ->assertStatus(422)->assertJsonPath('code', 'ORDER_CANCELLED');

        $this->assertSame(2, IpCase::query()->count());
    }

    public function test_order_data_scope_and_tenant_isolation(): void
    {
        $f = $this->makeFixture();
        $customerA = $this->makeCustomer($f['tenant'], [
            'name' => '客户A', 'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $customerB = $this->makeCustomer($f['tenant'], [
            'name' => '客户B', 'owner_user_id' => $f['salesB']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $orderA = $this->postJson('/api/v1/orders', $this->manualOrderPayload($customerA->id))
            ->assertStatus(201)->json('data');

        $this->actingAsUser($f['salesB']);
        $orderB = $this->postJson('/api/v1/orders', $this->manualOrderPayload($customerB->id))
            ->assertStatus(201)->json('data');

        $this->actingAsUser($f['salesA']);
        $this->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $orderA['id']);

        $this->getJson("/api/v1/orders/{$orderB['id']}")->assertStatus(403);
        $this->putJson("/api/v1/orders/{$orderB['id']}", $this->manualOrderPayload($customerB->id))->assertStatus(403);
        $this->patchJson("/api/v1/orders/{$orderB['id']}/status", ['status' => 'in_progress'])->assertStatus(403);
        $this->postJson("/api/v1/orders/{$orderB['id']}/generate-cases")->assertStatus(403);

        $this->actingAsUser($f['manager']);
        $this->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // 跨租户 404
        $otherTenant = $this->makeTenant('t2');
        $otherCustomer = $this->makeCustomer($otherTenant, ['name' => '其他租户客户']);
        $otherOrder = Order::query()->create([
            'tenant_id' => $otherTenant->id,
            'order_no' => 'DD-'.uniqid(),
            'customer_id' => $otherCustomer->id,
            'order_date' => '2026-12-26',
            'total_amount' => 100,
            'received_amount' => 0,
            'status' => OrderStatus::Pending,
            'owner_user_id' => $this->makeUser($otherTenant)->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $this->getJson("/api/v1/orders/{$otherOrder->id}")->assertStatus(404);
        $this->patchJson("/api/v1/orders/{$otherOrder->id}/status", ['status' => 'in_progress'])->assertStatus(404);
        $this->postJson("/api/v1/orders/{$otherOrder->id}/generate-cases")->assertStatus(404);
    }
}
