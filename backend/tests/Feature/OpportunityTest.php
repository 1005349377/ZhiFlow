<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\DataScope;
use App\Enums\OpportunityStatus;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Opportunity;
use App\Models\OpportunityStage;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpportunityTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'customers.view', 'customers.create', 'customers.update', 'customers.status', 'customers.assign',
        'contacts.view', 'contacts.create', 'contacts.update', 'contacts.delete',
        'opportunities.view', 'opportunities.create', 'opportunities.update', 'opportunities.stage',
        'opportunity-stages.view', 'opportunity-stages.manage',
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

        return compact('tenant', 'sales', 'manager', 'salesA', 'salesB');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeStage(Tenant $tenant, string $code, string $name, array $attributes = []): OpportunityStage
    {
        return OpportunityStage::query()->create(array_merge([
            'tenant_id' => $tenant->id,
            'code' => $code,
            'name' => $name,
            'sort' => 0,
            'is_won' => false,
            'is_lost' => false,
            'status' => 'active',
        ], $attributes));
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
    private function makeOpportunity(Tenant $tenant, array $attributes = []): Opportunity
    {
        $customer = $attributes['customer'] ?? null;
        unset($attributes['customer']);

        return Opportunity::query()->create(array_merge([
            'tenant_id' => $tenant->id,
            'opportunity_no' => 'SJ-'.uniqid(),
            'customer_id' => $customer?->id ?? $this->makeCustomer($tenant)->id,
            'name' => '商机 '.uniqid(),
            'service_type' => 'trademark',
            'amount' => 10000,
            'probability' => 30,
            'stage' => 'initial',
            'owner_user_id' => $this->makeUser($tenant)->id,
            'status' => OpportunityStatus::Open,
        ], $attributes));
    }

    public function test_opportunity_stage_config_crud_and_in_use_guard(): void
    {
        $f = $this->makeFixture();
        $this->actingAsUser($f['manager']);

        $created = $this->postJson('/api/v1/opportunity-stages', [
            'code' => 'initial',
            'name' => '初步接洽',
            'sort' => 0,
        ])->assertStatus(201)
            ->assertJsonPath('data.code', 'initial')
            ->assertJsonPath('data.status', 'active');

        $stageId = $created->json('data.id');

        $this->postJson('/api/v1/opportunity-stages', [
            'code' => 'initial',
            'name' => '重复编码',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->postJson('/api/v1/opportunity-stages', [
            'code' => 'invalid_stage',
            'name' => '非法阶段',
            'is_won' => true,
            'is_lost' => true,
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->putJson("/api/v1/opportunity-stages/{$stageId}", [
            'name' => '初步沟通',
            'sort' => 5,
        ])->assertOk()->assertJsonPath('data.name', '初步沟通');

        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $this->postJson('/api/v1/opportunities', [
            'customer_id' => $customer->id,
            'name' => '商标注册商机',
            'service_type' => 'trademark',
            'amount' => 10000,
            'probability' => 40,
            'stage' => 'initial',
        ])->assertStatus(201);

        $this->actingAsUser($f['manager']);
        $this->deleteJson("/api/v1/opportunity-stages/{$stageId}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'STAGE_IN_USE');

        $unused = $this->postJson('/api/v1/opportunity-stages', [
            'code' => 'unused',
            'name' => '未使用阶段',
        ])->assertStatus(201)->json('data');

        $this->deleteJson("/api/v1/opportunity-stages/{$unused['id']}")->assertOk();
        $this->assertDatabaseMissing('opportunity_stages', ['id' => $unused['id']]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'opportunity_stage.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'opportunity_stage.deleted']);

        $noManage = $this->makeUserWithPermissions($f['tenant'], ['opportunity-stages.view'], [
            'name' => '仅查看阶段', 'department_id' => $f['sales']->id,
        ]);
        $this->actingAsUser($noManage);
        $this->getJson('/api/v1/opportunity-stages')->assertOk();
        $this->postJson('/api/v1/opportunity-stages', ['code' => 'x', 'name' => '无权创建'])
            ->assertStatus(403);
    }

    public function test_opportunity_create_list_data_scope_and_tenant_isolation(): void
    {
        $f = $this->makeFixture();
        $this->makeStage($f['tenant'], 'initial', '初步接洽', ['sort' => 0]);

        $customerA = $this->makeCustomer($f['tenant'], [
            'name' => '客户A', 'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $customerB = $this->makeCustomer($f['tenant'], [
            'name' => '客户B', 'owner_user_id' => $f['salesB']->id, 'department_id' => $f['sales']->id,
        ]);
        $contactA = Contact::query()->create([
            'tenant_id' => $f['tenant']->id,
            'customer_id' => $customerA->id,
            'name' => '联系人A',
            'is_primary' => true,
        ]);
        $contactB = Contact::query()->create([
            'tenant_id' => $f['tenant']->id,
            'customer_id' => $customerB->id,
            'name' => '联系人B',
        ]);

        $this->actingAsUser($f['salesA']);

        $created = $this->postJson('/api/v1/opportunities', [
            'customer_id' => $customerA->id,
            'contact_id' => $contactA->id,
            'name' => '商标注册商机',
            'service_type' => 'trademark',
            'amount' => 50000,
            'probability' => 40,
            'stage' => 'initial',
            'expected_close_date' => '2027-01-31',
            'owner_user_id' => $f['salesA']->id,
        ])->assertStatus(201)
            ->assertJsonPath('data.name', '商标注册商机')
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.stage', 'initial')
            ->assertJsonPath('data.owner_user_id', $f['salesA']->id)
            ->assertJsonPath('data.department_id', $f['sales']->id)
            ->assertJsonPath('data.customer.name', '客户A');

        $this->assertMatchesRegularExpression('/^SJ-\d{4}-0001$/', $created->json('data.opportunity_no'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'opportunity.created', 'subject_id' => $created->json('data.id')]);

        // 无权客户不能创建商机
        $this->postJson('/api/v1/opportunities', [
            'customer_id' => $customerB->id,
            'name' => '越权商机',
            'service_type' => 'trademark',
            'amount' => 1000,
            'probability' => 10,
        ])->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');

        // 联系人必须属于所选客户
        $this->postJson('/api/v1/opportunities', [
            'customer_id' => $customerA->id,
            'contact_id' => $contactB->id,
            'name' => '联系人错误',
            'service_type' => 'trademark',
            'amount' => 1000,
            'probability' => 10,
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        // 概率与阶段校验
        $this->postJson('/api/v1/opportunities', [
            'customer_id' => $customerA->id,
            'name' => '概率错误',
            'service_type' => 'trademark',
            'amount' => 1000,
            'probability' => 101,
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->postJson('/api/v1/opportunities', [
            'customer_id' => $customerA->id,
            'name' => '阶段错误',
            'service_type' => 'trademark',
            'amount' => 1000,
            'probability' => 10,
            'stage' => 'not_exists',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $opportunityB = $this->makeOpportunity($f['tenant'], [
            'customer_id' => $customerB->id,
            'customer' => $customerB,
            'name' => '销售B的商机',
            'owner_user_id' => $f['salesB']->id,
            'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $this->getJson('/api/v1/opportunities')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', '商标注册商机');

        $this->getJson("/api/v1/opportunities/{$opportunityB->id}")
            ->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->actingAsUser($f['manager']);
        $this->getJson('/api/v1/opportunities')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);
        $this->getJson("/api/v1/opportunities/{$opportunityB->id}")->assertOk();

        // 跨租户 404
        $otherTenant = $this->makeTenant('t2');
        $otherStage = $this->makeStage($otherTenant, 'initial', '初步接洽');
        $otherCustomer = $this->makeCustomer($otherTenant, ['name' => '其他租户客户']);
        $otherOpportunity = $this->makeOpportunity($otherTenant, [
            'customer_id' => $otherCustomer->id,
            'customer' => $otherCustomer,
            'stage' => $otherStage->code,
            'owner_user_id' => $f['salesA']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $this->getJson("/api/v1/opportunities/{$otherOpportunity->id}")->assertStatus(404);
        $this->putJson("/api/v1/opportunities/{$otherOpportunity->id}", [
            'customer_id' => $customerA->id,
            'name' => '越权',
            'service_type' => 'trademark',
            'amount' => 1,
            'probability' => 1,
            'owner_user_id' => $f['salesA']->id,
        ])->assertStatus(404);
        $this->patchJson("/api/v1/opportunities/{$otherOpportunity->id}/stage", ['stage' => 'initial'])
            ->assertStatus(404);

        $noPermission = $this->makeUser($f['tenant'], ['name' => '无权限员工']);
        $this->actingAsUser($noPermission);
        $this->getJson('/api/v1/opportunities')->assertStatus(403);
    }

    public function test_opportunity_update_and_stage_change_flow(): void
    {
        $f = $this->makeFixture();
        $this->makeStage($f['tenant'], 'initial', '初步接洽', ['sort' => 0]);
        $this->makeStage($f['tenant'], 'proposal', '方案报价', ['sort' => 20]);
        $this->makeStage($f['tenant'], 'won', '赢单', ['sort' => 40, 'is_won' => true]);
        $this->makeStage($f['tenant'], 'lost', '输单', ['sort' => 50, 'is_lost' => true]);

        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $contact = Contact::query()->create([
            'tenant_id' => $f['tenant']->id,
            'customer_id' => $customer->id,
            'name' => '联系人A',
        ]);

        $this->actingAsUser($f['salesA']);

        $opportunity = $this->postJson('/api/v1/opportunities', [
            'customer_id' => $customer->id,
            'name' => '专利申请商机',
            'service_type' => 'patent',
            'amount' => 10000,
            'probability' => 30,
            'stage' => 'initial',
        ])->assertStatus(201)->json('data');

        $id = $opportunity['id'];

        $this->putJson("/api/v1/opportunities/{$id}", [
            'customer_id' => $customer->id,
            'contact_id' => $contact->id,
            'name' => '发明专利申请商机',
            'service_type' => 'patent',
            'amount' => 20000,
            'probability' => 50,
            'expected_close_date' => '2027-02-28',
            'owner_user_id' => $f['salesA']->id,
            'remark' => '重点跟进',
        ])->assertOk()
            ->assertJsonPath('data.name', '发明专利申请商机')
            ->assertJsonPath('data.amount', '20000.00')
            ->assertJsonPath('data.probability', 50)
            ->assertJsonPath('data.contact.name', '联系人A');

        $this->assertDatabaseHas('audit_logs', ['action' => 'opportunity.updated', 'subject_id' => $id]);

        // 阶段变更：方案报价
        $this->patchJson("/api/v1/opportunities/{$id}/stage", ['stage' => 'proposal'])
            ->assertOk()
            ->assertJsonPath('data.stage', 'proposal')
            ->assertJsonPath('data.status', 'open');

        // 输单必须填写原因
        $this->patchJson("/api/v1/opportunities/{$id}/stage", ['stage' => 'lost'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'LOST_REASON_REQUIRED');

        $this->patchJson("/api/v1/opportunities/{$id}/stage", [
            'stage' => 'lost',
            'lost_reason' => '客户预算不足',
        ])->assertOk()
            ->assertJsonPath('data.status', 'lost')
            ->assertJsonPath('data.probability', 0)
            ->assertJsonPath('data.lost_reason', '客户预算不足');

        // 赢单：概率 100，清空输单原因
        $this->patchJson("/api/v1/opportunities/{$id}/stage", ['stage' => 'won'])
            ->assertOk()
            ->assertJsonPath('data.status', 'won')
            ->assertJsonPath('data.probability', 100)
            ->assertJsonPath('data.lost_reason', null);

        // 重新打开
        $this->patchJson("/api/v1/opportunities/{$id}/stage", ['stage' => 'proposal'])
            ->assertOk()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.lost_reason', null);

        $this->assertDatabaseHas('audit_logs', ['action' => 'opportunity.stage_changed', 'subject_id' => $id]);

        $viewer = $this->makeUserWithPermissions($f['tenant'], ['opportunities.view'], [
            'name' => '只读商机', 'department_id' => $f['sales']->id, 'data_scope' => DataScope::Company,
        ]);
        $this->actingAsUser($viewer);
        $this->patchJson("/api/v1/opportunities/{$id}/stage", ['stage' => 'proposal'])
            ->assertStatus(403);

        $this->actingAsUser($viewer);
        $this->putJson("/api/v1/opportunities/{$id}", [
            'customer_id' => $customer->id,
            'name' => '修改失败',
            'service_type' => 'patent',
            'amount' => 20000,
            'probability' => 50,
            'owner_user_id' => $f['salesA']->id,
        ])->assertStatus(403);
    }
}
