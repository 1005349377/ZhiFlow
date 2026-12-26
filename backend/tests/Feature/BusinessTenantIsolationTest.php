<?php

namespace Tests\Feature;

use App\Enums\DataScope;
use App\Models\AuditLog;
use App\Models\Contact;
use App\Models\Contract;
use App\Models\ContractAttachment;
use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\IpCase;
use App\Models\IpCaseAttachment;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\OpportunityStage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\Refund;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 业务数据跨租户隔离（列表、详情、导出、附件）
 */
class BusinessTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'customers.view',
        'contacts.view',
        'leads.view',
        'follow-ups.view',
        'opportunities.view',
        'quotes.view',
        'contracts.view', 'contracts.attachments',
        'orders.view',
        'ip-cases.view', 'ip-cases.attachments',
        'payments.view', 'payments.void',
        'refunds.view', 'refunds.approve',
        'reports.view', 'reports.export',
        'audit-logs.view',
    ];

    /**
     * @return array<string, mixed>
     */
    private function makeFixture(): array
    {
        Storage::fake('local');

        $tenantA = $this->makeTenant('tenant-a');
        $tenantB = $this->makeTenant('tenant-b');

        $adminA = $this->makeUserWithPermissions($tenantA, self::PERMISSIONS, [
            'name' => '租户A管理员',
            'data_scope' => DataScope::Company,
        ]);

        $dataA = $this->seedTenantBusinessData($tenantA, 'A');
        $dataB = $this->seedTenantBusinessData($tenantB, 'B');

        AuditLog::query()->forceCreate([
            'tenant_id' => $tenantB->id,
            'action' => 'tenant_b.only',
            'created_at' => now(),
        ]);

        return compact('tenantA', 'tenantB', 'adminA', 'dataA', 'dataB');
    }

    /**
     * @return array<string, mixed>
     */
    private function seedTenantBusinessData(Tenant $tenant, string $label): array
    {
        $department = $this->makeDepartment($tenant, 'DEPT_'.$label);
        $owner = $this->makeUser($tenant, [
            'name' => '租户'.$label.'员工',
            'department_id' => $department->id,
            'data_scope' => DataScope::SelfOnly,
        ]);

        $customer = Customer::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'customer_no' => 'KH-'.$label.'-0001',
            'name' => '租户'.$label.'客户',
            'customer_type' => 'company',
            'status' => 'active',
            'level' => 'normal',
            'owner_user_id' => $owner->id,
            'department_id' => $department->id,
        ]);

        $contact = Contact::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'name' => '租户'.$label.'联系人',
            'is_primary' => true,
        ]);

        $lead = Lead::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'lead_no' => 'XS-'.$label.'-0001',
            'company_name' => '租户'.$label.'线索',
            'status' => 'assigned',
            'owner_user_id' => $owner->id,
            'department_id' => $department->id,
            'created_by' => $owner->id,
        ]);

        $followUp = FollowUp::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'customer_id' => $customer->id,
            'user_id' => $owner->id,
            'type' => 'call',
            'content' => '租户'.$label.'跟进记录',
        ]);

        OpportunityStage::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'code' => 'initial',
            'name' => '初步接洽',
            'sort' => 0,
            'is_won' => false,
            'is_lost' => false,
            'status' => 'active',
        ]);

        $opportunity = Opportunity::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'opportunity_no' => 'SJ-'.$label.'-0001',
            'customer_id' => $customer->id,
            'name' => '租户'.$label.'商机',
            'service_type' => 'trademark',
            'amount' => 1000,
            'probability' => 30,
            'stage' => 'initial',
            'status' => 'open',
            'owner_user_id' => $owner->id,
            'department_id' => $department->id,
        ]);

        $quote = Quote::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'quote_no' => 'BJ-'.$label.'-0001',
            'customer_id' => $customer->id,
            'opportunity_id' => $opportunity->id,
            'quote_date' => '2026-12-26',
            'subtotal' => 1000,
            'discount_amount' => 0,
            'total_amount' => 1000,
            'status' => 'draft',
        ]);

        $contract = Contract::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'contract_no' => 'HT-'.$label.'-0001',
            'customer_id' => $customer->id,
            'quote_id' => $quote->id,
            'name' => '租户'.$label.'合同',
            'sign_date' => '2026-12-26',
            'total_amount' => 1000,
            'status' => 'signed',
            'owner_user_id' => $owner->id,
            'department_id' => $department->id,
        ]);

        $contractAttachmentPath = "contracts/{$tenant->id}/{$contract->id}/contract.pdf";
        Storage::disk('local')->put($contractAttachmentPath, 'contract-content');
        $contractAttachment = ContractAttachment::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'contract_id' => $contract->id,
            'file_name' => 'contract.pdf',
            'file_path' => $contractAttachmentPath,
            'file_size' => 16,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $owner->id,
        ]);

        $order = Order::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'order_no' => 'DD-'.$label.'-0001',
            'customer_id' => $customer->id,
            'contract_id' => $contract->id,
            'order_date' => '2026-12-26',
            'total_amount' => 1000,
            'received_amount' => 100,
            'status' => 'pending',
            'owner_user_id' => $owner->id,
            'department_id' => $department->id,
        ]);

        $ipCase = IpCase::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'case_no' => 'AJ-'.$label.'-0001',
            'case_type' => 'trademark',
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'case_name' => '租户'.$label.'案件',
            'status' => 'draft',
            'owner_user_id' => $owner->id,
            'department_id' => $department->id,
        ]);

        $caseAttachmentPath = "cases/{$tenant->id}/{$ipCase->id}/evidence.pdf";
        Storage::disk('local')->put($caseAttachmentPath, 'case-content');
        $caseAttachment = IpCaseAttachment::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'ip_case_id' => $ipCase->id,
            'file_name' => 'evidence.pdf',
            'file_path' => $caseAttachmentPath,
            'file_size' => 12,
            'mime_type' => 'application/pdf',
            'uploaded_by' => $owner->id,
        ]);

        $payment = Payment::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'payment_no' => 'SK-'.$label.'-0001',
            'customer_id' => $customer->id,
            'order_id' => $order->id,
            'amount' => 100,
            'payment_method' => 'bank',
            'paid_at' => '2026-12-26 10:00:00',
            'status' => 'confirmed',
            'received_by' => $owner->id,
        ]);

        $refund = Refund::query()->forceCreate([
            'tenant_id' => $tenant->id,
            'refund_no' => 'TK-'.$label.'-0001',
            'payment_id' => $payment->id,
            'order_id' => $order->id,
            'amount' => 20,
            'reason' => '租户'.$label.'退款',
            'status' => 'pending',
            'requested_by' => $owner->id,
        ]);

        return compact(
            'department', 'owner', 'customer', 'contact', 'lead', 'followUp',
            'opportunity', 'quote', 'contract', 'contractAttachment',
            'order', 'ipCase', 'caseAttachment', 'payment', 'refund'
        );
    }

    public function test_business_lists_reports_and_exports_do_not_leak_other_tenant(): void
    {
        $f = $this->makeFixture();
        $dataA = $f['dataA'];

        $this->actingAsUser($f['adminA']);

        $endpoints = [
            '/api/v1/customers' => $dataA['customer']->id,
            '/api/v1/contacts' => $dataA['contact']->id,
            '/api/v1/leads' => $dataA['lead']->id,
            '/api/v1/follow-ups' => $dataA['followUp']->id,
            '/api/v1/opportunities' => $dataA['opportunity']->id,
            '/api/v1/quotes' => $dataA['quote']->id,
            '/api/v1/contracts' => $dataA['contract']->id,
            '/api/v1/orders' => $dataA['order']->id,
            '/api/v1/ip-cases' => $dataA['ipCase']->id,
            '/api/v1/payments' => $dataA['payment']->id,
            '/api/v1/refunds' => $dataA['refund']->id,
        ];

        foreach ($endpoints as $url => $expectedId) {
            $this->getJson($url)
                ->assertOk()
                ->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.id', $expectedId);
        }

        $this->getJson('/api/v1/audit-logs')
            ->assertOk()
            ->assertJsonMissing(['action' => 'tenant_b.only']);

        $summary = $this->getJson('/api/v1/reports/summary')->assertOk()->json('data');
        $this->assertSame(1, $summary['customers']['total']);
        $this->assertSame(1, $summary['leads']['total']);
        $this->assertSame(1, $summary['opportunities']['count']);
        $this->assertSame(1, $summary['contracts']['count']);
        $this->assertSame(1, $summary['orders']['count']);
        $this->assertSame(1, $summary['cases']['total']);
        $this->assertSame(1, $summary['finance']['payment_count']);
        $this->assertSame(1, $summary['finance']['refund_pending_count']);

        $export = $this->get('/api/v1/reports/export?type=customers');
        $export->assertOk();
        $content = $export->streamedContent();
        $this->assertStringContainsString('租户A客户', $content);
        $this->assertStringNotContainsString('租户B客户', $content);
    }

    public function test_cross_tenant_business_resource_access_returns_404(): void
    {
        $f = $this->makeFixture();
        $dataB = $f['dataB'];

        $this->actingAsUser($f['adminA']);

        $this->getJson("/api/v1/customers/{$dataB['customer']->id}")->assertStatus(404);
        $this->getJson("/api/v1/contacts/{$dataB['contact']->id}")->assertStatus(404);
        $this->getJson("/api/v1/leads/{$dataB['lead']->id}")->assertStatus(404);
        $this->getJson("/api/v1/follow-ups/{$dataB['followUp']->id}")->assertStatus(404);
        $this->getJson("/api/v1/opportunities/{$dataB['opportunity']->id}")->assertStatus(404);
        $this->getJson("/api/v1/quotes/{$dataB['quote']->id}")->assertStatus(404);
        $this->getJson("/api/v1/contracts/{$dataB['contract']->id}")->assertStatus(404);
        $this->getJson("/api/v1/orders/{$dataB['order']->id}")->assertStatus(404);
        $this->getJson("/api/v1/ip-cases/{$dataB['ipCase']->id}")->assertStatus(404);
        $this->getJson("/api/v1/payments/{$dataB['payment']->id}")->assertStatus(404);
        $this->patchJson("/api/v1/payments/{$dataB['payment']->id}/void")->assertStatus(404);
        $this->getJson("/api/v1/refunds/{$dataB['refund']->id}")->assertStatus(404);
        $this->patchJson("/api/v1/refunds/{$dataB['refund']->id}/status", ['status' => 'approved'])
            ->assertStatus(404);

        // 附件下载、删除与上传均不能跨租户
        $this->get("/api/v1/contracts/{$dataB['contract']->id}/attachments/{$dataB['contractAttachment']->id}/download")
            ->assertStatus(404);
        $this->deleteJson("/api/v1/contracts/{$dataB['contract']->id}/attachments/{$dataB['contractAttachment']->id}")
            ->assertStatus(404);
        $this->post(
            "/api/v1/contracts/{$dataB['contract']->id}/attachments",
            ['file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')],
            ['Accept' => 'application/json']
        )->assertStatus(404);

        $this->get("/api/v1/ip-cases/{$dataB['ipCase']->id}/attachments/{$dataB['caseAttachment']->id}/download")
            ->assertStatus(404);
        $this->deleteJson("/api/v1/ip-cases/{$dataB['ipCase']->id}/attachments/{$dataB['caseAttachment']->id}")
            ->assertStatus(404);
        $this->post(
            "/api/v1/ip-cases/{$dataB['ipCase']->id}/attachments",
            ['file' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')],
            ['Accept' => 'application/json']
        )->assertStatus(404);

        // 被拒绝的跨租户请求不得改动对方数据
        $this->assertDatabaseHas('payments', ['id' => $dataB['payment']->id, 'status' => 'confirmed']);
        $this->assertDatabaseHas('refunds', ['id' => $dataB['refund']->id, 'status' => 'pending']);
        $this->assertDatabaseHas('contract_attachments', ['id' => $dataB['contractAttachment']->id]);
        $this->assertDatabaseHas('ip_case_attachments', ['id' => $dataB['caseAttachment']->id]);
    }
}
