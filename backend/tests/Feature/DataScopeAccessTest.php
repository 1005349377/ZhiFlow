<?php

namespace Tests\Feature;

use App\Enums\DataScope;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\IpCase;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 接口层数据权限：四种数据范围、部门子树与跨模块列表/报表/写操作
 */
class DataScopeAccessTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'customers.view', 'customers.update', 'customers.status',
        'contracts.view', 'orders.view', 'ip-cases.view',
        'payments.view', 'refunds.view', 'reports.view',
    ];

    /**
     * @return array<string, mixed>
     */
    private function makeFixture(): array
    {
        $tenant = $this->makeTenant('t1');
        $hq = $this->makeDepartment($tenant, 'HQ');
        $sales = $this->makeDepartment($tenant, 'SALES', $hq);
        $salesEast = $this->makeDepartment($tenant, 'SALES_EAST', $sales);
        $cases = $this->makeDepartment($tenant, 'CASES', $hq);

        $selfUser = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '本人销售', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $deptUser = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '本部门销售', 'department_id' => $sales->id, 'data_scope' => DataScope::Department,
        ]);
        $manager = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售经理', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfAndSubordinates,
        ]);
        $eastUser = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '华东销售', 'department_id' => $salesEast->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $companyUser = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '全公司审计', 'department_id' => $cases->id, 'data_scope' => DataScope::Company,
        ]);

        $customers = [
            'self' => $this->makeCustomer($tenant, '本人客户', $selfUser->id, $sales->id),
            'dept' => $this->makeCustomer($tenant, '本部门客户', $deptUser->id, $sales->id),
            'east' => $this->makeCustomer($tenant, '华东客户', $eastUser->id, $salesEast->id),
            'cases' => $this->makeCustomer($tenant, '案件部客户', $companyUser->id, $cases->id),
        ];

        return compact(
            'tenant', 'hq', 'sales', 'salesEast', 'cases',
            'selfUser', 'deptUser', 'manager', 'eastUser', 'companyUser', 'customers'
        );
    }

    private function makeCustomer($tenant, string $name, int $ownerId, int $departmentId): Customer
    {
        return Customer::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'customer_no' => 'KH-'.uniqid(),
            'name' => $name,
            'customer_type' => 'company',
            'status' => 'active',
            'level' => 'normal',
            'owner_user_id' => $ownerId,
            'department_id' => $departmentId,
        ]);
    }

    private function seedModuleRecord($tenant, Customer $customer, int $ownerId, int $departmentId, string $suffix): array
    {
        $contract = Contract::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'contract_no' => 'HT-'.$suffix,
            'customer_id' => $customer->id,
            'name' => '合同-'.$suffix,
            'sign_date' => '2026-12-26',
            'total_amount' => 1000,
            'status' => 'signed',
            'owner_user_id' => $ownerId,
            'department_id' => $departmentId,
        ]);

        $order = Order::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'order_no' => 'DD-'.$suffix,
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'order_date' => '2026-12-26',
            'total_amount' => 1000,
            'received_amount' => 100,
            'status' => 'pending',
            'owner_user_id' => $ownerId,
            'department_id' => $departmentId,
        ]);

        $case = IpCase::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'case_no' => 'AJ-'.$suffix,
            'case_type' => 'trademark',
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'case_name' => '案件-'.$suffix,
            'status' => 'draft',
            'owner_user_id' => $ownerId,
            'department_id' => $departmentId,
        ]);

        $payment = Payment::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'payment_no' => 'SK-'.$suffix,
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'amount' => 100,
            'payment_method' => 'bank',
            'paid_at' => '2026-12-26 10:00:00',
            'status' => 'confirmed',
            'received_by' => $ownerId,
        ]);

        $refund = Refund::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'refund_no' => 'TK-'.$suffix,
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'amount' => 20,
            'reason' => '部分退款',
            'status' => 'pending',
            'requested_by' => $ownerId,
        ]);

        return compact('contract', 'order', 'case', 'payment', 'refund');
    }

    public function test_customer_list_and_write_access_follow_data_scope(): void
    {
        $f = $this->makeFixture();
        $customers = $f['customers'];

        $expectations = [
            [$f['selfUser'], 1],
            [$f['deptUser'], 2],
            [$f['manager'], 3],
            [$f['eastUser'], 1],
            [$f['companyUser'], 4],
        ];

        foreach ($expectations as [$user, $expectedTotal]) {
            $this->actingAsUser($user);
            $this->getJson('/api/v1/customers')
                ->assertOk()
                ->assertJsonPath('meta.total', $expectedTotal);
        }

        // 本人范围：可读可改自己客户，不能读写其他部门/下属客户
        $this->actingAsUser($f['selfUser']);
        $this->getJson("/api/v1/customers/{$customers['self']->id}")->assertOk();
        $this->getJson("/api/v1/customers/{$customers['dept']->id}")->assertStatus(403);
        $this->putJson("/api/v1/customers/{$customers['dept']->id}", [
            'name' => '越权修改',
            'customer_type' => 'company',
            'owner_user_id' => $f['selfUser']->id,
        ])->assertStatus(403);
        $this->patchJson("/api/v1/customers/{$customers['dept']->id}/status", ['status' => 'inactive'])
            ->assertStatus(403);

        // 本人及下属范围：可见子部门客户，但不可见平级部门客户
        $this->actingAsUser($f['manager']);
        $this->getJson("/api/v1/customers/{$customers['east']->id}")->assertOk();
        $this->getJson("/api/v1/customers/{$customers['cases']->id}")->assertStatus(403);

        // 全公司范围：可见全部并可写
        $this->actingAsUser($f['companyUser']);
        $this->getJson("/api/v1/customers/{$customers['cases']->id}")->assertOk();
        $this->patchJson("/api/v1/customers/{$customers['cases']->id}/status", ['status' => 'inactive'])
            ->assertOk();
    }

    public function test_module_lists_and_reports_follow_data_scope(): void
    {
        $f = $this->makeFixture();

        $this->seedModuleRecord($f['tenant'], $f['customers']['self'], $f['selfUser']->id, $f['sales']->id, 'SELF');
        $this->seedModuleRecord($f['tenant'], $f['customers']['east'], $f['eastUser']->id, $f['salesEast']->id, 'EAST');

        $selfEndpoints = [
            '/api/v1/contracts',
            '/api/v1/orders',
            '/api/v1/ip-cases',
            '/api/v1/payments',
            '/api/v1/refunds',
        ];

        // 本人范围：各模块仅可见自己的一条记录
        $this->actingAsUser($f['selfUser']);
        foreach ($selfEndpoints as $url) {
            $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 1);
        }

        $selfSummary = $this->getJson('/api/v1/reports/summary')->assertOk()->json('data');
        $this->assertSame(1, $selfSummary['contracts']['count']);
        $this->assertSame(1, $selfSummary['orders']['count']);
        $this->assertSame(1, $selfSummary['cases']['total']);
        $this->assertSame(1, $selfSummary['finance']['payment_count']);
        $this->assertSame(1, $selfSummary['finance']['refund_pending_count']);

        // 本人及下属范围：可见本部门与子部门两条记录
        $this->actingAsUser($f['manager']);
        foreach ($selfEndpoints as $url) {
            $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 2);
        }

        $managerSummary = $this->getJson('/api/v1/reports/summary')->assertOk()->json('data');
        $this->assertSame(2, $managerSummary['contracts']['count']);
        $this->assertSame(2, $managerSummary['orders']['count']);
        $this->assertSame(2, $managerSummary['cases']['total']);
        $this->assertSame(2, $managerSummary['finance']['payment_count']);
        $this->assertSame(2, $managerSummary['finance']['refund_pending_count']);

        // 全公司范围：同样仅两条（不存在越租户数据）
        $this->actingAsUser($f['companyUser']);
        foreach ($selfEndpoints as $url) {
            $this->getJson($url)->assertOk()->assertJsonPath('meta.total', 2);
        }
    }
}
