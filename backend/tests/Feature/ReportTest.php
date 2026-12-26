<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\DataScope;
use App\Enums\IpCaseStatus;
use App\Enums\LeadStatus;
use App\Enums\OpportunityStatus;
use App\Enums\OrderStatus;
use App\Enums\ServiceCategory;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\IpCase;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\OpportunityStage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private const SALES_PERMISSIONS = [
        'reports.view', 'customers.view', 'orders.view', 'payments.view', 'refunds.view',
    ];

    /**
     * @return array<string, mixed>
     */
    private function makeFixture(): array
    {
        $tenant = $this->makeTenant('t1');
        $sales = $this->makeDepartment($tenant, 'SALES');

        $salesA = $this->makeUserWithPermissions($tenant, self::SALES_PERMISSIONS, [
            'name' => '销售A', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $salesB = $this->makeUserWithPermissions($tenant, self::SALES_PERMISSIONS, [
            'name' => '销售B', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $manager = $this->makeUserWithPermissions($tenant, self::SALES_PERMISSIONS, [
            'name' => '销售经理', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfAndSubordinates,
        ]);

        OpportunityStage::query()->create([
            'tenant_id' => $tenant->id, 'code' => 'initial', 'name' => '初步接洽',
            'sort' => 0, 'is_won' => false, 'is_lost' => false, 'status' => 'active',
        ]);
        OpportunityStage::query()->create([
            'tenant_id' => $tenant->id, 'code' => 'won', 'name' => '赢单',
            'sort' => 10, 'is_won' => true, 'is_lost' => false, 'status' => 'active',
        ]);

        return compact('tenant', 'sales', 'salesA', 'salesB', 'manager');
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

    private function makeOrder(Tenant $tenant, Customer $customer, User $owner, int $departmentId, float $total, float $received = 0): Order
    {
        return Order::query()->create([
            'tenant_id' => $tenant->id,
            'order_no' => 'DD-'.uniqid(),
            'customer_id' => $customer->id,
            'order_date' => '2026-12-21',
            'total_amount' => $total,
            'received_amount' => $received,
            'status' => OrderStatus::InProgress,
            'owner_user_id' => $owner->id,
            'department_id' => $departmentId,
        ]);
    }

    private function makePayment(Tenant $tenant, Customer $customer, Order $order, User $receiver, float $amount, string $status = 'confirmed'): Payment
    {
        return Payment::query()->create([
            'tenant_id' => $tenant->id,
            'payment_no' => 'SK-'.uniqid(),
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'amount' => $amount,
            'payment_method' => 'bank',
            'paid_at' => '2026-12-22 10:00:00',
            'status' => $status,
            'received_by' => $receiver->id,
        ]);
    }

    /**
     * 为指定销售构造一组业务数据
     */
    private function seedBusinessData(Tenant $tenant, User $owner, int $departmentId, float $scale): array
    {
        $customer = $this->makeCustomer($tenant, [
            'name' => $owner->name.'的客户',
            'owner_user_id' => $owner->id,
            'department_id' => $departmentId,
        ]);

        Lead::query()->create([
            'tenant_id' => $tenant->id,
            'lead_no' => 'XS-'.uniqid(),
            'company_name' => $owner->name.'线索1',
            'status' => LeadStatus::Converted,
            'owner_user_id' => $owner->id,
            'department_id' => $departmentId,
            'created_by' => $owner->id,
        ]);
        Lead::query()->create([
            'tenant_id' => $tenant->id,
            'lead_no' => 'XS-'.uniqid(),
            'company_name' => $owner->name.'线索2',
            'status' => LeadStatus::New,
            'owner_user_id' => $owner->id,
            'department_id' => $departmentId,
            'created_by' => $owner->id,
        ]);

        Opportunity::query()->create([
            'tenant_id' => $tenant->id,
            'opportunity_no' => 'SJ-'.uniqid(),
            'customer_id' => $customer->id,
            'name' => $owner->name.'商机',
            'service_type' => 'trademark',
            'amount' => 5000 * $scale,
            'probability' => 50,
            'stage' => 'initial',
            'owner_user_id' => $owner->id,
            'department_id' => $departmentId,
            'status' => OpportunityStatus::Open,
        ]);

        Contract::query()->create([
            'tenant_id' => $tenant->id,
            'contract_no' => 'HT-'.uniqid(),
            'customer_id' => $customer->id,
            'name' => $owner->name.'合同',
            'sign_date' => '2026-12-20',
            'total_amount' => 8000 * $scale,
            'status' => ContractStatus::Signed,
            'owner_user_id' => $owner->id,
            'department_id' => $departmentId,
        ]);

        $order = $this->makeOrder($tenant, $customer, $owner, $departmentId, 3000 * $scale, 2000 * $scale);

        $payment = $this->makePayment($tenant, $customer, $order, $owner, 2000 * $scale);

        Refund::query()->create([
            'tenant_id' => $tenant->id,
            'refund_no' => 'TK-'.uniqid(),
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'amount' => 500 * $scale,
            'reason' => '部分退款',
            'status' => 'paid',
            'requested_by' => $owner->id,
            'approved_by' => $owner->id,
            'approved_at' => '2026-12-23 10:00:00',
            'refunded_at' => '2026-12-23 12:00:00',
        ]);

        Refund::query()->create([
            'tenant_id' => $tenant->id,
            'refund_no' => 'TK-'.uniqid(),
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'amount' => 300 * $scale,
            'reason' => '待审批退款',
            'status' => 'pending',
            'requested_by' => $owner->id,
        ]);

        IpCase::query()->create([
            'tenant_id' => $tenant->id,
            'case_no' => 'AJ-'.uniqid(),
            'case_type' => ServiceCategory::Trademark,
            'customer_id' => $customer->id,
            'case_name' => $owner->name.'商标案件',
            'status' => IpCaseStatus::Draft,
            'owner_user_id' => $owner->id,
            'department_id' => $departmentId,
            'created_by' => $owner->id,
        ]);

        return compact('customer', 'order', 'payment');
    }

    public function test_report_summary_applies_data_scope_and_tenant(): void
    {
        $f = $this->makeFixture();
        $this->seedBusinessData($f['tenant'], $f['salesA'], $f['sales']->id, 1);
        $this->seedBusinessData($f['tenant'], $f['salesB'], $f['sales']->id, 2);

        // 其他租户数据不应出现在当前租户报表
        $otherTenant = $this->makeTenant('t2');
        $otherDept = $this->makeDepartment($otherTenant, 'OTHER');
        $otherUser = $this->makeUser($otherTenant, ['name' => '其他租户员工']);
        $this->seedBusinessData($otherTenant, $otherUser, $otherDept->id, 10);

        $this->actingAsUser($f['salesA']);
        $summary = $this->getJson('/api/v1/reports/summary')
            ->assertOk()
            ->assertJsonPath('data.customers.total', 1)
            ->assertJsonPath('data.customers.new_count', 1)
            ->assertJsonPath('data.leads.total', 2)
            ->assertJsonPath('data.leads.converted', 1)
            ->assertJsonPath('data.leads.conversion_rate', 50)
            ->assertJsonPath('data.opportunities.count', 1)
            ->assertJsonPath('data.opportunities.total_amount', '5000.00')
            ->assertJsonPath('data.opportunities.stages.0.stage', 'initial')
            ->assertJsonPath('data.opportunities.stages.0.stage_name', '初步接洽')
            ->assertJsonPath('data.opportunities.stages.0.count', 1)
            ->assertJsonPath('data.contracts.count', 1)
            ->assertJsonPath('data.contracts.signed_amount', '8000.00')
            ->assertJsonPath('data.orders.count', 1)
            ->assertJsonPath('data.orders.total_amount', '3000.00')
            ->assertJsonPath('data.orders.received_amount', '2000.00')
            ->assertJsonPath('data.orders.outstanding_amount', '1000.00')
            ->assertJsonPath('data.finance.payment_total', '2000.00')
            ->assertJsonPath('data.finance.refund_paid_total', '500.00')
            ->assertJsonPath('data.finance.refund_pending_count', 1)
            ->assertJsonPath('data.finance.refund_pending_amount', '300.00')
            ->assertJsonPath('data.finance.net_received', '1500.00')
            ->assertJsonPath('data.cases.total', 1)
            ->assertJsonPath('data.cases.by_type.0.case_type', 'trademark')
            ->assertJsonPath('data.cases.by_type.0.count', 1)
            ->assertJsonPath('data.cases.by_status.0.status', 'draft')
            ->assertJsonCount(1, 'data.performance.by_owner')
            ->assertJsonPath('data.performance.by_owner.0.owner_name', '销售A')
            ->assertJsonPath('data.performance.by_owner.0.order_amount', '3000.00')
            ->assertJsonCount(1, 'data.performance.by_department');

        $this->assertCount(6, $summary->json('data.customers.trend'));
        $this->assertCount(6, $summary->json('data.finance.monthly'));

        // 销售经理（本人及下属）可见两名销售数据
        $this->actingAsUser($f['manager']);
        $this->getJson('/api/v1/reports/summary')
            ->assertOk()
            ->assertJsonPath('data.customers.total', 2)
            ->assertJsonPath('data.orders.count', 2)
            ->assertJsonPath('data.orders.total_amount', '9000.00')
            ->assertJsonPath('data.finance.payment_total', '6000.00')
            ->assertJsonPath('data.finance.net_received', '4500.00')
            ->assertJsonPath('data.cases.total', 2)
            ->assertJsonCount(2, 'data.performance.by_owner');

        // 日期范围过滤
        $this->actingAsUser($f['salesA']);
        $this->getJson('/api/v1/reports/summary?date_from=2099-01-01&date_to=2099-12-31')
            ->assertOk()
            ->assertJsonPath('data.customers.total', 1)
            ->assertJsonPath('data.customers.new_count', 0)
            ->assertJsonPath('data.orders.count', 0)
            ->assertJsonPath('data.finance.payment_total', '0.00');

        // 非法日期范围
        $this->getJson('/api/v1/reports/summary?date_from=2026-12-31&date_to=2026-01-01')
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_report_export_permission_scope_and_audit(): void
    {
        $f = $this->makeFixture();
        $this->seedBusinessData($f['tenant'], $f['salesA'], $f['sales']->id, 1);

        // 无 reports.export 权限
        $this->actingAsUser($f['salesA']);
        $this->getJson('/api/v1/reports/export?type=payments')->assertStatus(403);

        // 具备导出权限且数据范围仅本人的导出用户
        $exporter = $this->makeUserWithPermissions($f['tenant'], [
            'reports.view', 'reports.export', 'payments.view',
        ], [
            'name' => '导出专员', 'department_id' => $f['sales']->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $exporterData = $this->seedBusinessData($f['tenant'], $exporter, $f['sales']->id, 1);

        $this->actingAsUser($exporter);
        $response = $this->get('/api/v1/reports/export?type=payments');
        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('attachment', (string) $response->headers->get('content-disposition'));

        $content = $response->streamedContent();
        $this->assertStringContainsString($exporterData['payment']->payment_no, $content);
        $this->assertStringNotContainsString('销售A', $content);
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.exported']);

        // 导出类型校验
        $this->getJson('/api/v1/reports/export?type=invalid')
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        // 导出其他类型同样遵循数据范围
        $cases = $this->get('/api/v1/reports/export?type=ip_cases&case_type=trademark');
        $cases->assertOk();
        $caseContent = $cases->streamedContent();
        $this->assertStringContainsString('导出专员商标案件', $caseContent);
        $this->assertStringNotContainsString('销售A商标案件', $caseContent);

        // 无 reports.view 权限
        $noPermission = $this->makeUser($f['tenant']);
        $this->actingAsUser($noPermission);
        $this->getJson('/api/v1/reports/summary')->assertStatus(403);
    }
}
