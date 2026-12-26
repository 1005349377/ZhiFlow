<?php

namespace Tests\Feature;

use App\Enums\ContractStatus;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\DataScope;
use App\Models\Contract;
use App\Models\Customer;
use App\Models\Quote;
use App\Models\ServiceItem;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContractTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'customers.view',
        'service-items.view', 'service-items.manage',
        'contracts.view', 'contracts.create', 'contracts.update', 'contracts.status', 'contracts.attachments',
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

    /**
     * @return array<string, mixed>
     */
    private function contractPayload(int $customerId, ?int $serviceItemId = null, ?int $quoteId = null): array
    {
        return [
            'customer_id' => $customerId,
            'quote_id' => $quoteId,
            'name' => '商标代理服务合同',
            'sign_date' => '2026-12-26',
            'start_date' => '2027-01-01',
            'end_date' => '2027-12-31',
            'remark' => '年度服务合同',
            'items' => [
                [
                    'service_item_id' => $serviceItemId,
                    'item_name' => '商标注册',
                    'quantity' => 2,
                    'unit_price' => 800,
                    'description' => '含官费与代理费',
                ],
                [
                    'item_name' => '商标查询',
                    'quantity' => 1,
                    'unit_price' => 300,
                    'description' => null,
                ],
            ],
        ];
    }

    public function test_service_item_management_and_validation(): void
    {
        $f = $this->makeFixture();
        $this->actingAsUser($f['salesA']);

        $this->getJson('/api/v1/service-items')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.code', 'TM-REG')
            ->assertJsonPath('data.0.category_label', '商标');

        $created = $this->postJson('/api/v1/service-items', [
            'code' => 'PT-APP',
            'name' => '发明专利申请',
            'category' => 'patent',
            'description' => '发明专利',
            'default_price' => 4500,
        ])->assertStatus(201)
            ->assertJsonPath('data.code', 'PT-APP')
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.default_price', '4500.00');

        $this->assertDatabaseHas('audit_logs', ['action' => 'service_item.created', 'subject_id' => $created->json('data.id')]);

        // 编码与名称租户内唯一
        $this->postJson('/api/v1/service-items', [
            'code' => 'PT-APP', 'name' => '另一个名称', 'category' => 'patent', 'default_price' => 1,
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->postJson('/api/v1/service-items', [
            'code' => 'OTHER', 'name' => '发明专利申请', 'category' => 'patent', 'default_price' => 1,
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->putJson("/api/v1/service-items/{$created->json('data.id')}", [
            'code' => 'PT-APP',
            'name' => '发明专利申请（更新）',
            'category' => 'patent',
            'default_price' => 5000,
            'status' => 'disabled',
        ])->assertOk()
            ->assertJsonPath('data.name', '发明专利申请（更新）')
            ->assertJsonPath('data.status', 'disabled')
            ->assertJsonPath('data.default_price', '5000.00');

        $this->assertDatabaseHas('audit_logs', ['action' => 'service_item.updated', 'subject_id' => $created->json('data.id')]);

        // 无维护权限不可写
        $viewer = $this->makeUserWithPermissions($f['tenant'], ['service-items.view'], [
            'department_id' => $f['sales']->id, 'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($viewer);
        $this->getJson('/api/v1/service-items')->assertOk();
        $this->postJson('/api/v1/service-items', [
            'code' => 'X', 'name' => 'X', 'category' => 'other', 'default_price' => 1,
        ])->assertStatus(403);

        // 跨租户不可访问
        $otherTenant = $this->makeTenant('t2');
        $otherItem = ServiceItem::query()->create([
            'tenant_id' => $otherTenant->id,
            'code' => 'TM-REG', 'name' => '商标注册', 'category' => 'trademark', 'default_price' => 800, 'status' => 'active',
        ]);
        $this->actingAsUser($f['salesA']);
        $this->putJson("/api/v1/service-items/{$otherItem->id}", [
            'code' => 'TM-REG', 'name' => '商标注册', 'category' => 'trademark', 'default_price' => 800,
        ])->assertStatus(404);
    }

    public function test_contract_create_calculates_amount_and_generates_number(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $quote = Quote::query()->create([
            'tenant_id' => $f['tenant']->id,
            'quote_no' => 'BJ-2026-0001',
            'customer_id' => $customer->id,
            'quote_date' => '2026-12-26',
            'subtotal' => 1900,
            'discount_amount' => 0,
            'total_amount' => 1900,
            'status' => 'accepted',
        ]);

        $this->actingAsUser($f['salesA']);

        $payload = $this->contractPayload($customer->id, $f['serviceItem']->id, $quote->id);
        // 前端伪造合计应被忽略
        $payload['total_amount'] = 1;

        $created = $this->postJson('/api/v1/contracts', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.total_amount', '1900.00')
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.items.0.amount', '1600.00')
            ->assertJsonPath('data.items.1.amount', '300.00')
            ->assertJsonPath('data.quote.id', $quote->id)
            ->assertJsonPath('data.owner.name', '销售A');

        $this->assertMatchesRegularExpression('/^HT-\d{4}-0001$/', $created->json('data.contract_no'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'contract.created', 'subject_id' => $created->json('data.id')]);

        $second = $this->postJson('/api/v1/contracts', $this->contractPayload($customer->id))
            ->assertStatus(201);
        $this->assertMatchesRegularExpression('/^HT-\d{4}-0002$/', $second->json('data.contract_no'));

        // 明细为空
        $invalid = $this->contractPayload($customer->id);
        $invalid['items'] = [];
        $this->postJson('/api/v1/contracts', $invalid)
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        // 结束日期早于开始日期
        $invalid = $this->contractPayload($customer->id);
        $invalid['end_date'] = '2026-01-01';
        $this->postJson('/api/v1/contracts', $invalid)
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        // 报价不属于客户
        $otherCustomer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $this->postJson('/api/v1/contracts', $this->contractPayload($otherCustomer->id, null, $quote->id))
            ->assertStatus(422)
            ->assertJsonPath('code', 'QUOTE_CUSTOMER_MISMATCH');
    }

    public function test_contract_update_only_draft_and_status_transitions(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $contract = $this->postJson('/api/v1/contracts', $this->contractPayload($customer->id))
            ->assertStatus(201)->json('data');
        $id = $contract['id'];

        $this->putJson("/api/v1/contracts/{$id}", [
            'customer_id' => $customer->id,
            'name' => '调整后的合同',
            'start_date' => '2027-02-01',
            'end_date' => '2028-01-31',
            'remark' => '调整明细',
            'items' => [
                ['item_name' => '专利申请', 'quantity' => 3, 'unit_price' => 2000, 'description' => '含年费'],
            ],
        ])->assertOk()
            ->assertJsonPath('data.name', '调整后的合同')
            ->assertJsonPath('data.total_amount', '6000.00')
            ->assertJsonPath('data.items.0.item_name', '专利申请');

        $this->assertDatabaseCount('contract_items', 1);
        $this->assertDatabaseHas('audit_logs', ['action' => 'contract.updated', 'subject_id' => $id]);

        // 草稿不能直接签署
        $this->patchJson("/api/v1/contracts/{$id}/status", ['status' => 'signed'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'CONTRACT_STATUS_INVALID');

        $this->patchJson("/api/v1/contracts/{$id}/status", ['status' => 'pending'])
            ->assertOk()->assertJsonPath('data.status', 'pending');

        // 待签署不可编辑
        $this->putJson("/api/v1/contracts/{$id}", $this->contractPayload($customer->id))
            ->assertStatus(422)
            ->assertJsonPath('code', 'CONTRACT_NOT_EDITABLE');

        $this->patchJson("/api/v1/contracts/{$id}/status", ['status' => 'signed'])
            ->assertOk()->assertJsonPath('data.status', 'signed');

        $this->assertDatabaseHas('audit_logs', ['action' => 'contract.status_changed', 'subject_id' => $id]);

        $this->patchJson("/api/v1/contracts/{$id}/status", ['status' => 'terminated'])
            ->assertOk()->assertJsonPath('data.status', 'terminated');

        // 终态不能再变更
        $this->patchJson("/api/v1/contracts/{$id}/status", ['status' => 'expired'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'CONTRACT_STATUS_INVALID');

        // 已签署可到期
        $contract2 = $this->postJson('/api/v1/contracts', $this->contractPayload($customer->id))
            ->assertStatus(201)->json('data');
        $this->patchJson("/api/v1/contracts/{$contract2['id']}/status", ['status' => 'pending'])->assertOk();
        $this->patchJson("/api/v1/contracts/{$contract2['id']}/status", ['status' => 'signed'])->assertOk();
        $this->patchJson("/api/v1/contracts/{$contract2['id']}/status", ['status' => 'expired'])
            ->assertOk()->assertJsonPath('data.status', 'expired');

        // 只读权限不可变更状态
        $viewer = $this->makeUserWithPermissions($f['tenant'], ['contracts.view'], [
            'department_id' => $f['sales']->id, 'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($viewer);
        $this->getJson('/api/v1/contracts')->assertOk();
        $this->patchJson("/api/v1/contracts/{$id}/status", ['status' => 'pending'])->assertStatus(403);

        $noPermission = $this->makeUser($f['tenant'], ['name' => '无权限员工']);
        $this->actingAsUser($noPermission);
        $this->getJson('/api/v1/contracts')->assertStatus(403);
    }

    public function test_contract_attachment_private_storage_and_download_auth(): void
    {
        Storage::fake('local');

        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $contract = $this->postJson('/api/v1/contracts', $this->contractPayload($customer->id))
            ->assertStatus(201)->json('data');
        $id = $contract['id'];

        $file = UploadedFile::fake()->create('contract.pdf', 120, 'application/pdf');

        $uploaded = $this->post(
            "/api/v1/contracts/{$id}/attachments",
            ['file' => $file],
            ['Accept' => 'application/json']
        )->assertStatus(201)
            ->assertJsonPath('data.file_name', 'contract.pdf')
            ->assertJsonPath('data.file_size', 120 * 1024);

        $attachmentId = $uploaded->json('data.id');
        $attachment = \App\Models\ContractAttachment::query()->findOrFail($attachmentId);
        $this->assertStringStartsWith("contracts/{$f['tenant']->id}/{$id}/", $attachment->file_path);
        Storage::disk('local')->assertExists($attachment->file_path);

        $this->assertDatabaseHas('audit_logs', ['action' => 'contract.attachment_uploaded', 'subject_id' => $id]);

        // 合同详情返回附件，但不暴露存储路径
        $this->getJson("/api/v1/contracts/{$id}")
            ->assertOk()
            ->assertJsonPath('data.attachments.0.id', $attachmentId)
            ->assertJsonMissingPath('data.attachments.0.file_path');

        // 下载需鉴权
        $this->get("/api/v1/contracts/{$id}/attachments/{$attachmentId}/download")
            ->assertOk();

        // 无权限用户无法下载
        $noPermission = $this->makeUser($f['tenant'], ['name' => '无权限员工']);
        $this->actingAsUser($noPermission);
        $this->get("/api/v1/contracts/{$id}/attachments/{$attachmentId}/download")->assertStatus(403);

        // 其他销售人员无权访问
        $this->actingAsUser($f['salesB']);
        $this->getJson("/api/v1/contracts/{$id}")->assertStatus(403);
        $this->get("/api/v1/contracts/{$id}/attachments/{$attachmentId}/download")->assertStatus(403);

        // 只读合同权限可下载但不能上传
        $viewer = $this->makeUserWithPermissions($f['tenant'], ['contracts.view'], [
            'department_id' => $f['sales']->id, 'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($viewer);
        $this->get("/api/v1/contracts/{$id}/attachments/{$attachmentId}/download")->assertOk();
        $file2 = UploadedFile::fake()->create('other.pdf', 10, 'application/pdf');
        $this->post(
            "/api/v1/contracts/{$id}/attachments",
            ['file' => $file2],
            ['Accept' => 'application/json']
        )->assertStatus(403);

        // 上传非法类型被拒绝
        $this->actingAsUser($f['salesA']);
        $bad = UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload');
        $this->post(
            "/api/v1/contracts/{$id}/attachments",
            ['file' => $bad],
            ['Accept' => 'application/json']
        )->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        // 删除附件同时清理文件
        $this->deleteJson("/api/v1/contracts/{$id}/attachments/{$attachmentId}")->assertOk();
        Storage::disk('local')->assertMissing($attachment->file_path);
        $this->assertDatabaseMissing('contract_attachments', ['id' => $attachmentId]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'contract.attachment_deleted', 'subject_id' => $id]);

        // 跨租户访问 404
        $otherTenant = $this->makeTenant('t2');
        $otherCustomer = $this->makeCustomer($otherTenant, ['name' => '其他租户客户']);
        $otherContract = Contract::query()->create([
            'tenant_id' => $otherTenant->id,
            'contract_no' => 'HT-'.uniqid(),
            'customer_id' => $otherCustomer->id,
            'name' => '其他租户合同',
            'total_amount' => 100,
            'status' => ContractStatus::Draft,
            'owner_user_id' => $this->makeUser($otherTenant)->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $this->getJson("/api/v1/contracts/{$otherContract->id}")->assertStatus(404);
        $this->patchJson("/api/v1/contracts/{$otherContract->id}/status", ['status' => 'pending'])->assertStatus(404);
        $file3 = UploadedFile::fake()->create('x.pdf', 10, 'application/pdf');
        $this->post(
            "/api/v1/contracts/{$otherContract->id}/attachments",
            ['file' => $file3],
            ['Accept' => 'application/json']
        )->assertStatus(404);
    }

    public function test_contract_data_scope(): void
    {
        $f = $this->makeFixture();
        $customerA = $this->makeCustomer($f['tenant'], [
            'name' => '客户A', 'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $customerB = $this->makeCustomer($f['tenant'], [
            'name' => '客户B', 'owner_user_id' => $f['salesB']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $contractA = $this->postJson('/api/v1/contracts', $this->contractPayload($customerA->id))
            ->assertStatus(201)->json('data');

        $this->actingAsUser($f['salesB']);
        $contractB = $this->postJson('/api/v1/contracts', $this->contractPayload($customerB->id))
            ->assertStatus(201)->json('data');

        $this->actingAsUser($f['salesA']);
        $this->getJson('/api/v1/contracts')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $contractA['id']);

        $this->getJson("/api/v1/contracts/{$contractB['id']}")->assertStatus(403);
        $this->putJson("/api/v1/contracts/{$contractB['id']}", $this->contractPayload($customerB->id))->assertStatus(403);
        $this->patchJson("/api/v1/contracts/{$contractB['id']}/status", ['status' => 'pending'])->assertStatus(403);

        $this->actingAsUser($f['manager']);
        $this->getJson('/api/v1/contracts')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // 按客户筛选
        $this->getJson("/api/v1/contracts?customer_id={$customerA->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $contractA['id']);
    }
}
