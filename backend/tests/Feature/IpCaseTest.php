<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\DataScope;
use App\Enums\OrderStatus;
use App\Models\AuditLog;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\IpCase;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ServiceItem;
use App\Models\Tenant;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class IpCaseTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'customers.view',
        'orders.view', 'orders.create', 'orders.generate_cases',
        'ip-cases.view', 'ip-cases.create', 'ip-cases.update', 'ip-cases.status',
        'ip-cases.events', 'ip-cases.attachments',
    ];

    /**
     * @return array<string, mixed>
     */
    private function makeFixture(): array
    {
        $tenant = $this->makeTenant('t1');
        $sales = $this->makeDepartment($tenant, 'SALES');
        $casesDept = $this->makeDepartment($tenant, 'CASES');

        $manager = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '案件主管', 'department_id' => $casesDept->id, 'data_scope' => DataScope::SelfAndSubordinates,
        ]);
        $salesA = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售A', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $salesB = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售B', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $handler = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '经办人甲', 'department_id' => $casesDept->id, 'data_scope' => DataScope::SelfOnly,
        ]);

        return compact('tenant', 'sales', 'casesDept', 'manager', 'salesA', 'salesB', 'handler');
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
     * @return array<string, mixed>
     */
    private function casePayload(int $customerId, array $overrides = []): array
    {
        return array_merge([
            'case_type' => 'trademark',
            'customer_id' => $customerId,
            'case_name' => '知枢商标注册申请',
            'applicant_name' => '示例申请人有限公司',
            'application_no' => 'TM-2026-0001',
            'category_or_class' => '第 35 类',
            'jurisdiction' => '中国商标局',
            'filing_date' => '2026-12-20',
            'remark' => '加急办理',
        ], $overrides);
    }

    public function test_case_create_update_list_filters_and_data_scope(): void
    {
        $f = $this->makeFixture();
        $customerA = $this->makeCustomer($f['tenant'], [
            'name' => '客户A', 'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $customerB = $this->makeCustomer($f['tenant'], [
            'name' => '客户B', 'owner_user_id' => $f['salesB']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $created = $this->postJson('/api/v1/ip-cases', $this->casePayload($customerA->id, [
            'handler_user_id' => $f['handler']->id,
            'next_deadline_at' => '2027-01-10 10:00:00',
        ]))->assertStatus(201)
            ->assertJsonPath('data.case_type', 'trademark')
            ->assertJsonPath('data.case_type_label', '商标')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.case_name', '知枢商标注册申请')
            ->assertJsonPath('data.applicant_name', '示例申请人有限公司')
            ->assertJsonPath('data.application_no', 'TM-2026-0001')
            ->assertJsonPath('data.category_or_class', '第 35 类')
            ->assertJsonPath('data.handler.id', $f['handler']->id)
            ->assertJsonPath('data.owner.id', $f['salesA']->id)
            ->assertJsonPath('data.department.id', $f['sales']->id)
            ->assertJsonPath('data.filing_date', '2026-12-20');

        $this->assertMatchesRegularExpression('/^AJ-\d{4}-0001$/', $created->json('data.case_no'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'ip_case.created', 'subject_id' => $created->json('data.id')]);

        $id = $created->json('data.id');

        $second = $this->postJson('/api/v1/ip-cases', $this->casePayload($customerA->id, [
            'case_type' => 'patent',
            'case_name' => '发明专利申请',
        ]))->assertStatus(201);
        $this->assertMatchesRegularExpression('/^AJ-\d{4}-0002$/', $second->json('data.case_no'));

        // 更新基础信息（next_deadline_at 不在更新请求中，保持不变）
        $this->putJson("/api/v1/ip-cases/{$id}", $this->casePayload($customerA->id, [
            'case_name' => '知枢商标注册申请（更新）',
            'category_or_class' => '第 42 类',
            'handler_user_id' => $f['handler']->id,
            'next_deadline_at' => '2030-01-01 00:00:00',
        ]))->assertOk()
            ->assertJsonPath('data.case_name', '知枢商标注册申请（更新）')
            ->assertJsonPath('data.category_or_class', '第 42 类')
            ->assertJsonPath('data.next_deadline_at', '2027-01-10T10:00:00+00:00');

        $this->assertDatabaseHas('audit_logs', ['action' => 'ip_case.updated', 'subject_id' => $id]);

        // 筛选
        $this->getJson('/api/v1/ip-cases?case_type=trademark')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);

        $this->getJson('/api/v1/ip-cases?keyword=发明专利申请')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.case_type', 'patent');

        $this->getJson("/api/v1/ip-cases?customer_id={$customerA->id}&status=draft")
            ->assertOk()->assertJsonPath('meta.total', 2);

        $this->getJson("/api/v1/ip-cases?handler_user_id={$f['handler']->id}")
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);

        $this->getJson('/api/v1/ip-cases?deadline_from=2027-01-01&deadline_to=2027-01-31')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $id);

        // 数据范围：销售B 只看到自己的案件
        $this->actingAsUser($f['salesB']);
        $caseB = $this->postJson('/api/v1/ip-cases', $this->casePayload($customerB->id, [
            'case_name' => '客户B版权登记', 'case_type' => 'copyright',
        ]))->assertStatus(201)->json('data');

        $this->getJson('/api/v1/ip-cases')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $caseB['id']);
        $this->getJson("/api/v1/ip-cases/{$id}")->assertStatus(403);
        $this->putJson("/api/v1/ip-cases/{$id}", $this->casePayload($customerA->id))->assertStatus(403);
        $this->patchJson("/api/v1/ip-cases/{$id}/status", ['status' => 'preparing'])->assertStatus(403);

        // 案件主管（本部门）可见本部门经办案件：把案件B的负责人改为主管
        IpCase::query()->whereKey($caseB['id'])->update([
            'owner_user_id' => $f['manager']->id,
            'department_id' => $f['casesDept']->id,
        ]);
        $this->actingAsUser($f['manager']);
        $this->getJson('/api/v1/ip-cases')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $caseB['id']);

        // 无权限用户
        $outsider = $this->makeUser($f['tenant'], ['name' => '无权限员工']);
        $this->actingAsUser($outsider);
        $this->getJson('/api/v1/ip-cases')->assertStatus(403);
        $this->getJson('/api/v1/ip-case-deadlines')->assertStatus(403);

        // 校验：必填与订单归属
        $this->actingAsUser($f['salesA']);
        $this->postJson('/api/v1/ip-cases', ['case_type' => 'trademark', 'customer_id' => $customerA->id])
            ->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $order = Order::query()->create([
            'tenant_id' => $f['tenant']->id,
            'order_no' => 'DD-2026-0001',
            'customer_id' => $customerA->id,
            'order_date' => '2026-12-26',
            'total_amount' => 100,
            'received_amount' => 0,
            'status' => OrderStatus::Pending,
            'owner_user_id' => $f['salesA']->id,
            'department_id' => $f['sales']->id,
        ]);

        // 订单可见但不属于所选客户
        $orderForB = Order::query()->create([
            'tenant_id' => $f['tenant']->id,
            'order_no' => 'DD-2026-0002',
            'customer_id' => $customerB->id,
            'order_date' => '2026-12-26',
            'total_amount' => 100,
            'received_amount' => 0,
            'status' => OrderStatus::Pending,
            'owner_user_id' => $f['salesA']->id,
            'department_id' => $f['sales']->id,
        ]);

        $this->postJson('/api/v1/ip-cases', $this->casePayload($customerA->id, [
            'order_id' => $orderForB->id,
        ]))->assertStatus(422)->assertJsonPath('code', 'ORDER_CUSTOMER_MISMATCH');

        // 订单明细属于其他订单
        $order2 = Order::query()->create([
            'tenant_id' => $f['tenant']->id,
            'order_no' => 'DD-2026-0003',
            'customer_id' => $customerA->id,
            'order_date' => '2026-12-26',
            'total_amount' => 100,
            'received_amount' => 0,
            'status' => OrderStatus::Pending,
            'owner_user_id' => $f['salesA']->id,
            'department_id' => $f['sales']->id,
        ]);

        $orderItem = OrderItem::query()->create([
            'tenant_id' => $f['tenant']->id,
            'order_id' => $order2->id,
            'item_name' => '商标注册',
            'quantity' => 1,
            'unit_price' => 100,
            'amount' => 100,
            'service_category' => 'trademark',
        ]);

        $this->postJson('/api/v1/ip-cases', $this->casePayload($customerA->id, [
            'order_id' => $order->id,
            'order_item_id' => $orderItem->id,
        ]))->assertStatus(422)->assertJsonPath('code', 'ORDER_ITEM_MISMATCH');

        // 跨租户 404
        $otherTenant = $this->makeTenant('t2');
        $otherCustomer = $this->makeCustomer($otherTenant, ['name' => '其他租户客户']);
        $otherCase = IpCase::query()->create([
            'tenant_id' => $otherTenant->id,
            'case_no' => 'AJ-'.uniqid(),
            'case_type' => 'trademark',
            'customer_id' => $otherCustomer->id,
            'case_name' => '其他租户案件',
            'status' => 'draft',
            'owner_user_id' => $this->makeUser($otherTenant)->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $this->getJson("/api/v1/ip-cases/{$otherCase->id}")->assertStatus(404);
        $this->patchJson("/api/v1/ip-cases/{$otherCase->id}/status", ['status' => 'preparing'])->assertStatus(404);
        $this->patchJson("/api/v1/ip-cases/{$otherCase->id}/deadline", ['next_deadline_at' => '2027-01-01'])
            ->assertStatus(404);
    }

    public function test_case_status_transitions_and_deadline_audit(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $case = $this->postJson('/api/v1/ip-cases', $this->casePayload($customer->id))
            ->assertStatus(201)->json('data');
        $id = $case['id'];

        // 非法流转
        $this->patchJson("/api/v1/ip-cases/{$id}/status", ['status' => 'completed'])
            ->assertStatus(422)->assertJsonPath('code', 'CASE_STATUS_INVALID');

        foreach (['preparing', 'submitted', 'in_review', 'completed'] as $status) {
            $this->patchJson("/api/v1/ip-cases/{$id}/status", ['status' => $status])
                ->assertOk()->assertJsonPath('data.status', $status);
        }

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'ip_case.status_changed',
            'subject_id' => $id,
        ]);

        // 终态不可变更
        $this->patchJson("/api/v1/ip-cases/{$id}/status", ['status' => 'withdrawn'])
            ->assertStatus(422)->assertJsonPath('code', 'CASE_STATUS_INVALID');

        // 期限变更留痕
        $this->patchJson("/api/v1/ip-cases/{$id}/deadline", ['next_deadline_at' => '2027-02-01 09:00:00'])
            ->assertOk()
            ->assertJsonPath('data.next_deadline_at', '2027-02-01T09:00:00+00:00');

        $this->assertDatabaseHas('audit_logs', ['action' => 'ip_case.deadline_changed', 'subject_id' => $id]);

        $this->patchJson("/api/v1/ip-cases/{$id}/deadline", ['next_deadline_at' => null])
            ->assertOk()
            ->assertJsonPath('data.next_deadline_at', null);

        $this->assertSame(2, AuditLog::query()->where('action', 'ip_case.deadline_changed')->where('subject_id', $id)->count());

        // 只读权限不可变更状态/期限
        $viewer = $this->makeUserWithPermissions($f['tenant'], ['ip-cases.view'], [
            'department_id' => $f['sales']->id, 'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($viewer);
        $this->getJson('/api/v1/ip-cases')->assertOk();
        $this->getJson("/api/v1/ip-cases/{$id}")->assertOk();
        $this->patchJson("/api/v1/ip-cases/{$id}/status", ['status' => 'preparing'])->assertStatus(403);
        $this->patchJson("/api/v1/ip-cases/{$id}/deadline", ['next_deadline_at' => '2027-03-01'])->assertStatus(403);
    }

    public function test_case_parties_crud_and_sensitive_audit(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $case = $this->postJson('/api/v1/ip-cases', $this->casePayload($customer->id))
            ->assertStatus(201)->json('data');
        $id = $case['id'];

        $party = $this->postJson("/api/v1/ip-cases/{$id}/parties", [
            'party_type' => 'applicant',
            'name' => '申请人甲公司',
            'identifier' => '91310000SECRETID001',
            'contact_info' => '13800000000',
            'remark' => '主申请人',
        ])->assertStatus(201)
            ->assertJsonPath('data.party_type', 'applicant')
            ->assertJsonPath('data.party_type_label', '申请人')
            ->assertJsonPath('data.name', '申请人甲公司');

        $partyId = $party->json('data.id');
        $this->assertDatabaseHas('audit_logs', ['action' => 'ip_case.party_created', 'subject_id' => $id]);

        // 审计快照不包含证件号与联系方式
        $log = AuditLog::query()->where('action', 'ip_case.party_created')->latest('id')->firstOrFail();
        $afterJson = json_encode($log->after, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('91310000SECRETID001', (string) $afterJson);
        $this->assertStringNotContainsString('13800000000', (string) $afterJson);

        $this->getJson("/api/v1/ip-cases/{$id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.parties')
            ->assertJsonPath('data.parties.0.id', $partyId);

        $this->putJson("/api/v1/ip-cases/{$id}/parties/{$partyId}", [
            'party_type' => 'right_holder',
            'name' => '权利人乙公司',
            'identifier' => null,
            'contact_info' => null,
            'remark' => null,
        ])->assertOk()
            ->assertJsonPath('data.party_type', 'right_holder')
            ->assertJsonPath('data.name', '权利人乙公司');

        $this->assertDatabaseHas('audit_logs', ['action' => 'ip_case.party_updated', 'subject_id' => $id]);

        // 非法主体类型
        $this->postJson("/api/v1/ip-cases/{$id}/parties", [
            'party_type' => 'invalid', 'name' => 'X',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        // 主体与案件不匹配 404
        $case2 = $this->postJson('/api/v1/ip-cases', $this->casePayload($customer->id, ['case_name' => '第二个案件']))
            ->assertStatus(201)->json('data');
        $this->putJson("/api/v1/ip-cases/{$case2['id']}/parties/{$partyId}", [
            'party_type' => 'applicant', 'name' => 'X',
        ])->assertStatus(404);

        $this->deleteJson("/api/v1/ip-cases/{$id}/parties/{$partyId}")->assertOk();
        $this->assertDatabaseMissing('ip_case_parties', ['id' => $partyId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ip_case.party_deleted', 'subject_id' => $id]);

        // 只读权限不可维护主体
        $viewer = $this->makeUserWithPermissions($f['tenant'], ['ip-cases.view'], [
            'department_id' => $f['sales']->id, 'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($viewer);
        $this->postJson("/api/v1/ip-cases/{$id}/parties", [
            'party_type' => 'applicant', 'name' => 'X',
        ])->assertStatus(403);
    }

    public function test_case_events_and_deadline_sync(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $case = $this->postJson('/api/v1/ip-cases', $this->casePayload($customer->id))
            ->assertStatus(201)->json('data');
        $id = $case['id'];

        $event = $this->postJson("/api/v1/ip-cases/{$id}/events", [
            'event_type' => 'submission',
            'event_date' => '2026-12-21',
            'title' => '提交商标注册申请',
            'content' => '已向商标局提交申请',
            'next_deadline_at' => '2027-01-20 09:00:00',
        ])->assertStatus(201)
            ->assertJsonPath('data.event_type', 'submission')
            ->assertJsonPath('data.event_type_label', '提交申请')
            ->assertJsonPath('data.event_date', '2026-12-21')
            ->assertJsonPath('data.operator.name', '销售A');

        $this->assertDatabaseHas('audit_logs', ['action' => 'ip_case.event_created', 'subject_id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ip_case.deadline_changed', 'subject_id' => $id]);

        // 事件携带下一期限时同步更新案件期限
        $this->getJson("/api/v1/ip-cases/{$id}")
            ->assertOk()
            ->assertJsonPath('data.next_deadline_at', '2027-01-20T09:00:00+00:00')
            ->assertJsonCount(1, 'data.events')
            ->assertJsonPath('data.events.0.id', $event->json('data.id'));

        // 不带期限的事件不改变案件期限
        $this->postJson("/api/v1/ip-cases/{$id}/events", [
            'event_type' => 'office_action',
            'event_date' => '2026-12-25',
            'title' => '收到审查意见',
        ])->assertStatus(201);

        $this->getJson("/api/v1/ip-cases/{$id}")
            ->assertOk()
            ->assertJsonPath('data.next_deadline_at', '2027-01-20T09:00:00+00:00')
            ->assertJsonCount(2, 'data.events');

        $events = $this->getJson("/api/v1/ip-cases/{$id}/events")
            ->assertOk()
            ->assertJsonCount(2, 'data');
        // 按事件日期倒序
        $this->assertSame('2026-12-25', $events->json('data.0.event_date'));

        // 无登记进度权限不可写事件
        $viewer = $this->makeUserWithPermissions($f['tenant'], ['ip-cases.view'], [
            'department_id' => $f['sales']->id, 'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($viewer);
        $this->getJson("/api/v1/ip-cases/{$id}/events")->assertOk();
        $this->postJson("/api/v1/ip-cases/{$id}/events", [
            'event_type' => 'other', 'event_date' => '2026-12-26', 'title' => 'X',
        ])->assertStatus(403);
    }

    public function test_case_attachments_private_storage_and_auth(): void
    {
        Storage::fake('local');

        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $case = $this->postJson('/api/v1/ip-cases', $this->casePayload($customer->id))
            ->assertStatus(201)->json('data');
        $id = $case['id'];

        $file = UploadedFile::fake()->create('evidence.pdf', 80, 'application/pdf');
        $uploaded = $this->post(
            "/api/v1/ip-cases/{$id}/attachments",
            ['file' => $file],
            ['Accept' => 'application/json']
        )->assertStatus(201)
            ->assertJsonPath('data.file_name', 'evidence.pdf')
            ->assertJsonPath('data.file_size', 80 * 1024);

        $attachmentId = $uploaded->json('data.id');
        $attachment = \App\Models\IpCaseAttachment::query()->findOrFail($attachmentId);
        $this->assertStringStartsWith("cases/{$f['tenant']->id}/{$id}/", $attachment->file_path);
        Storage::disk('local')->assertExists($attachment->file_path);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ip_case.attachment_uploaded', 'subject_id' => $id]);

        $this->getJson("/api/v1/ip-cases/{$id}")
            ->assertOk()
            ->assertJsonPath('data.attachments.0.id', $attachmentId)
            ->assertJsonMissingPath('data.attachments.0.file_path');

        $this->get("/api/v1/ip-cases/{$id}/attachments/{$attachmentId}/download")->assertOk();

        // 其他销售人员无权访问
        $this->actingAsUser($f['salesB']);
        $this->getJson("/api/v1/ip-cases/{$id}")->assertStatus(403);
        $this->get("/api/v1/ip-cases/{$id}/attachments/{$attachmentId}/download")->assertStatus(403);

        // 只读权限可下载不可上传/删除
        $viewer = $this->makeUserWithPermissions($f['tenant'], ['ip-cases.view'], [
            'department_id' => $f['sales']->id, 'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($viewer);
        $this->get("/api/v1/ip-cases/{$id}/attachments/{$attachmentId}/download")->assertOk();
        $file2 = UploadedFile::fake()->create('other.pdf', 10, 'application/pdf');
        $this->post(
            "/api/v1/ip-cases/{$id}/attachments",
            ['file' => $file2],
            ['Accept' => 'application/json']
        )->assertStatus(403);
        $this->deleteJson("/api/v1/ip-cases/{$id}/attachments/{$attachmentId}")->assertStatus(403);

        // 删除附件清理私有文件
        $this->actingAsUser($f['salesA']);
        $this->deleteJson("/api/v1/ip-cases/{$id}/attachments/{$attachmentId}")->assertOk();
        Storage::disk('local')->assertMissing($attachment->file_path);
        $this->assertDatabaseMissing('ip_case_attachments', ['id' => $attachmentId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'ip_case.attachment_deleted', 'subject_id' => $id]);

        // 跨租户 404
        $otherTenant = $this->makeTenant('t2');
        $otherCustomer = $this->makeCustomer($otherTenant, ['name' => '其他租户客户']);
        $otherCase = IpCase::query()->create([
            'tenant_id' => $otherTenant->id,
            'case_no' => 'AJ-'.uniqid(),
            'case_type' => 'trademark',
            'customer_id' => $otherCustomer->id,
            'case_name' => '其他租户案件',
            'status' => 'draft',
            'owner_user_id' => $this->makeUser($otherTenant)->id,
        ]);
        $file3 = UploadedFile::fake()->create('x.pdf', 10, 'application/pdf');
        $this->post(
            "/api/v1/ip-cases/{$otherCase->id}/attachments",
            ['file' => $file3],
            ['Accept' => 'application/json']
        )->assertStatus(404);
    }

    public function test_case_deadlines_reminder(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'name' => '期限客户', 'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $now = Carbon::now();
        $this->actingAsUser($f['salesA']);

        $overdue = $this->postJson('/api/v1/ip-cases', $this->casePayload($customer->id, [
            'case_name' => '逾期案件',
            'next_deadline_at' => $now->copy()->subDays(2)->toDateTimeString(),
        ]))->assertStatus(201)->json('data');

        $upcoming = $this->postJson('/api/v1/ip-cases', $this->casePayload($customer->id, [
            'case_name' => '即将到期案件',
            'next_deadline_at' => $now->copy()->addDays(3)->toDateTimeString(),
        ]))->assertStatus(201)->json('data');

        $far = $this->postJson('/api/v1/ip-cases', $this->casePayload($customer->id, [
            'case_name' => '远期案件',
            'next_deadline_at' => $now->copy()->addDays(30)->toDateTimeString(),
        ]))->assertStatus(201)->json('data');

        $terminal = $this->postJson('/api/v1/ip-cases', $this->casePayload($customer->id, [
            'case_name' => '已完成案件',
            'next_deadline_at' => $now->copy()->addDays(1)->toDateTimeString(),
        ]))->assertStatus(201)->json('data');
        IpCase::query()->whereKey($terminal['id'])->update(['status' => 'completed']);

        $result = $this->getJson('/api/v1/ip-case-deadlines?days=7')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.overdue', 1)
            ->assertJsonPath('meta.upcoming', 1)
            ->assertJsonPath('meta.days', 7)
            ->assertJsonPath('data.0.id', $overdue['id'])
            ->assertJsonPath('data.0.reminder_status', 'overdue')
            ->assertJsonPath('data.0.reminder_status_label', '已逾期')
            ->assertJsonPath('data.1.id', $upcoming['id'])
            ->assertJsonPath('data.1.reminder_status', 'upcoming')
            ->assertJsonPath('data.1.reminder_status_label', '即将到期');

        $this->assertLessThan(0, $result->json('data.0.days_left'));

        $this->getJson('/api/v1/ip-case-deadlines?days=7&status=overdue')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $overdue['id']);

        $this->getJson('/api/v1/ip-case-deadlines?days=7&status=upcoming')
            ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $upcoming['id']);

        $this->getJson('/api/v1/ip-case-deadlines?days=60')
            ->assertOk()->assertJsonPath('meta.total', 3);

        // 数据范围：销售B 看不到销售A 的案件
        $this->actingAsUser($f['salesB']);
        $this->getJson('/api/v1/ip-case-deadlines?days=7')
            ->assertOk()->assertJsonPath('meta.total', 0);

        $this->assertNotNull($far['id']);
    }

    public function test_order_generated_cases_appear_in_case_list_with_department(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'name' => '订单客户', 'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $serviceItem = ServiceItem::query()->create([
            'tenant_id' => $f['tenant']->id,
            'code' => 'TM-REG',
            'name' => '商标注册',
            'category' => 'trademark',
            'default_price' => 800,
            'status' => 'active',
        ]);

        $this->actingAsUser($f['salesA']);
        $order = $this->postJson('/api/v1/orders', [
            'customer_id' => $customer->id,
            'order_date' => '2026-12-26',
            'items' => [
                [
                    'service_item_id' => $serviceItem->id,
                    'item_name' => '商标注册',
                    'quantity' => 1,
                    'unit_price' => 800,
                    'service_category' => 'trademark',
                ],
            ],
        ])->assertStatus(201)->json('data');

        $generated = $this->postJson("/api/v1/orders/{$order['id']}/generate-cases")
            ->assertOk()->assertJsonPath('data.generated_count', 1);
        $caseId = $generated->json('data.cases.0.id');

        $this->getJson("/api/v1/ip-cases?order_id={$order['id']}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $caseId)
            ->assertJsonPath('data.0.order.id', $order['id'])
            ->assertJsonPath('data.0.department.id', $f['sales']->id);

        $this->getJson("/api/v1/ip-cases/{$caseId}")
            ->assertOk()
            ->assertJsonPath('data.order.id', $order['id'])
            ->assertJsonPath('data.order_item.item_name', '商标注册')
            ->assertJsonPath('data.customer.name', '订单客户');
    }
}
