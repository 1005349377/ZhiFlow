<?php

namespace Tests\Feature;

use App\Enums\DataScope;
use App\Enums\LeadStatus;
use App\Models\Lead;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'customers.view', 'customers.create', 'customers.update', 'customers.status', 'customers.assign',
        'contacts.view', 'contacts.create', 'contacts.update', 'contacts.delete',
        'customer-tags.view', 'customer-tags.manage',
        'leads.view', 'leads.create', 'leads.update', 'leads.assign', 'leads.status', 'leads.convert',
        'follow-ups.view', 'follow-ups.create',
    ];

    /**
     * @return array<string, mixed>
     */
    private function makeFixture(): array
    {
        $tenant = $this->makeTenant('t1');
        $hq = $this->makeDepartment($tenant, 'HQ');
        $sales = $this->makeDepartment($tenant, 'SALES', $hq);

        $manager = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售经理', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfAndSubordinates,
        ]);
        $salesA = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售A', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $salesB = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售B', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);

        return compact('tenant', 'hq', 'sales', 'manager', 'salesA', 'salesB');
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeLead(Tenant $tenant, array $attributes = []): Lead
    {
        return Lead::query()->create(array_merge([
            'tenant_id' => $tenant->id,
            'lead_no' => 'XS-'.uniqid(),
            'company_name' => '线索 '.uniqid(),
            'status' => LeadStatus::New,
        ], $attributes));
    }

    public function test_lead_create_list_and_data_scope(): void
    {
        $f = $this->makeFixture();

        $this->actingAsUser($f['salesA']);
        $created = $this->postJson('/api/v1/leads', [
            'company_name' => '苏州云智科技有限公司',
            'contact_name' => '徐女士',
            'phone' => '13700005566',
            'source' => 'referral',
        ])->assertStatus(201)
            ->assertJsonPath('data.status', 'assigned')
            ->assertJsonPath('data.owner_user_id', $f['salesA']->id)
            ->assertJsonPath('data.department_id', $f['sales']->id);

        $this->assertMatchesRegularExpression('/^XS-\d{4}-0001$/', $created->json('data.lead_no'));

        $this->assertDatabaseHas('lead_assignments', [
            'lead_id' => $created->json('data.id'),
            'from_user_id' => null,
            'to_user_id' => $f['salesA']->id,
            'action' => 'assign',
        ]);

        // 暂不分配：创建人仍可见，同部门他人不可见
        $unassigned = $this->postJson('/api/v1/leads', [
            'company_name' => '未分配线索',
            'owner_user_id' => null,
        ])->assertStatus(201)
            ->assertJsonPath('data.status', 'new')
            ->assertJsonPath('data.owner_user_id', null);

        $leadB = $this->makeLead($f['tenant'], [
            'company_name' => '销售B的线索',
            'status' => LeadStatus::Assigned,
            'owner_user_id' => $f['salesB']->id,
            'department_id' => $f['sales']->id,
            'created_by' => $f['salesB']->id,
        ]);

        $this->actingAsUser($f['salesA']);
        $this->getJson('/api/v1/leads')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson("/api/v1/leads/{$leadB->id}")
            ->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->actingAsUser($f['manager']);
        $this->getJson('/api/v1/leads')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        $this->getJson("/api/v1/leads/{$leadB->id}")->assertOk();

        $this->actingAsUser($f['salesA']);
        $this->getJson("/api/v1/leads/{$unassigned->json('data.id')}")->assertOk();
    }

    public function test_lead_assign_transfer_return_and_history(): void
    {
        $f = $this->makeFixture();
        $lead = $this->makeLead($f['tenant'], [
            'company_name' => '待分配线索',
            'status' => LeadStatus::New,
            'department_id' => $f['sales']->id,
            'created_by' => $f['salesA']->id,
        ]);

        $this->actingAsUser($f['salesA']);

        // 分配
        $this->postJson("/api/v1/leads/{$lead->id}/assign", [
            'action' => 'assign',
            'to_user_id' => $f['salesB']->id,
            'reason' => '分配给销售B',
        ])->assertOk()
            ->assertJsonPath('data.owner_user_id', $f['salesB']->id)
            ->assertJsonPath('data.status', 'assigned');

        // 分配后 salesA 仍为创建人可见，转派由经理操作
        $this->actingAsUser($f['manager']);

        // 已有负责人时再次分配应提示使用转派
        $this->postJson("/api/v1/leads/{$lead->id}/assign", [
            'action' => 'assign',
            'to_user_id' => $f['salesA']->id,
        ])->assertStatus(422)->assertJsonPath('code', 'LEAD_ALREADY_ASSIGNED');

        // 转派
        $this->postJson("/api/v1/leads/{$lead->id}/assign", [
            'action' => 'transfer',
            'to_user_id' => $f['salesA']->id,
            'reason' => '转派给销售A',
        ])->assertOk()
            ->assertJsonPath('data.owner_user_id', $f['salesA']->id)
            ->assertJsonPath('data.status', 'assigned');

        // 同一负责人转派无效
        $this->postJson("/api/v1/leads/{$lead->id}/assign", [
            'action' => 'transfer',
            'to_user_id' => $f['salesA']->id,
        ])->assertStatus(422)->assertJsonPath('code', 'LEAD_OWNER_UNCHANGED');

        // 退回线索池
        $this->postJson("/api/v1/leads/{$lead->id}/assign", [
            'action' => 'return',
            'reason' => '客户暂无需求',
        ])->assertOk()
            ->assertJsonPath('data.owner_user_id', null)
            ->assertJsonPath('data.status', 'new');

        $this->postJson("/api/v1/leads/{$lead->id}/assign", [
            'action' => 'return',
        ])->assertStatus(422)->assertJsonPath('code', 'LEAD_NOT_ASSIGNED');

        $this->getJson("/api/v1/lead-assignments?lead_id={$lead->id}")
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('data.0.action', 'return')
            ->assertJsonPath('data.1.action', 'transfer')
            ->assertJsonPath('data.2.action', 'assign');

        $this->assertDatabaseHas('audit_logs', ['action' => 'lead.assigned', 'subject_id' => $lead->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'lead.transferred', 'subject_id' => $lead->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'lead.returned', 'subject_id' => $lead->id]);

        // 缺少目标负责人
        $newLead = $this->makeLead($f['tenant'], ['department_id' => $f['sales']->id, 'created_by' => $f['salesA']->id]);
        $this->postJson("/api/v1/leads/{$newLead->id}/assign", ['action' => 'assign'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_lead_status_following_and_invalid(): void
    {
        $f = $this->makeFixture();
        $unassigned = $this->makeLead($f['tenant'], [
            'department_id' => $f['sales']->id, 'created_by' => $f['salesA']->id,
        ]);
        $assigned = $this->makeLead($f['tenant'], [
            'status' => LeadStatus::Assigned,
            'owner_user_id' => $f['salesA']->id,
            'department_id' => $f['sales']->id,
            'created_by' => $f['salesA']->id,
        ]);

        $this->actingAsUser($f['salesA']);

        $this->patchJson("/api/v1/leads/{$unassigned->id}/status", ['status' => 'following'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'LEAD_NOT_ASSIGNED');

        $this->patchJson("/api/v1/leads/{$assigned->id}/status", ['status' => 'following'])
            ->assertOk()
            ->assertJsonPath('data.status', 'following');

        $this->patchJson("/api/v1/leads/{$assigned->id}/status", ['status' => 'invalid'])
            ->assertOk()
            ->assertJsonPath('data.status', 'invalid');

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'lead.status_changed',
            'subject_id' => $assigned->id,
        ]);
    }

    public function test_lead_convert_creates_customer_and_is_idempotent(): void
    {
        $f = $this->makeFixture();

        $this->actingAsUser($f['salesA']);
        $lead = $this->postJson('/api/v1/leads', [
            'company_name' => '温州瑞丰鞋业有限公司',
            'contact_name' => '林先生',
            'phone' => '13900007788',
            'email' => 'lin@example.test',
            'source' => 'exhibition',
            'demand' => '商标注册需求',
            'owner_user_id' => $f['salesA']->id,
        ])->assertStatus(201)->json('data');

        $converted = $this->postJson("/api/v1/leads/{$lead['id']}/convert")
            ->assertStatus(201)
            ->assertJsonPath('meta.already_converted', false)
            ->assertJsonPath('data.name', '温州瑞丰鞋业有限公司')
            ->assertJsonPath('data.customer_type', 'company')
            ->assertJsonPath('data.owner_user_id', $f['salesA']->id)
            ->assertJsonPath('data.contacts.0.name', '林先生')
            ->assertJsonPath('data.contacts.0.is_primary', true);

        $customerId = $converted->json('data.id');
        $this->assertMatchesRegularExpression('/^KH-\d{4}-0001$/', $converted->json('data.customer_no'));

        $this->assertDatabaseHas('leads', [
            'id' => $lead['id'],
            'status' => 'converted',
            'customer_id' => $customerId,
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'lead.converted', 'subject_id' => $lead['id']]);

        // 重复提交转化请求：返回已有客户，不产生重复数据
        $this->postJson("/api/v1/leads/{$lead['id']}/convert")
            ->assertOk()
            ->assertJsonPath('meta.already_converted', true)
            ->assertJsonPath('data.id', $customerId);

        $this->assertDatabaseCount('customers', 1);
        $this->assertDatabaseCount('contacts', 1);
        $this->assertDatabaseCount('lead_assignments', 1);

        // 已转化线索不可编辑、不可变更负责人、不可变更状态
        $this->putJson("/api/v1/leads/{$lead['id']}", [
            'company_name' => '修改名称',
        ])->assertStatus(422)->assertJsonPath('code', 'LEAD_CONVERTED');

        $this->postJson("/api/v1/leads/{$lead['id']}/assign", [
            'action' => 'transfer', 'to_user_id' => $f['salesB']->id,
        ])->assertStatus(422)->assertJsonPath('code', 'LEAD_CONVERTED');

        $this->patchJson("/api/v1/leads/{$lead['id']}/status", ['status' => 'following'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'LEAD_CONVERTED');

        // 无效线索不能转化
        $invalid = $this->makeLead($f['tenant'], [
            'status' => LeadStatus::Invalid,
            'department_id' => $f['sales']->id,
            'created_by' => $f['salesA']->id,
        ]);
        $this->postJson("/api/v1/leads/{$invalid->id}/convert")
            ->assertStatus(422)
            ->assertJsonPath('code', 'LEAD_INVALID');
    }

    public function test_lead_cross_tenant_and_permission_guards(): void
    {
        $f = $this->makeFixture();

        $otherTenant = $this->makeTenant('t2');
        $otherLead = $this->makeLead($otherTenant, ['company_name' => '其他租户线索']);

        $this->actingAsUser($f['salesA']);

        $this->getJson("/api/v1/leads/{$otherLead->id}")->assertStatus(404);
        $this->putJson("/api/v1/leads/{$otherLead->id}", ['company_name' => '越权'])->assertStatus(404);
        $this->postJson("/api/v1/leads/{$otherLead->id}/assign", [
            'action' => 'assign', 'to_user_id' => $f['salesA']->id,
        ])->assertStatus(404);
        $this->postJson("/api/v1/leads/{$otherLead->id}/convert")->assertStatus(404);

        $noPermission = $this->makeUser($f['tenant'], ['name' => '无权限员工']);
        $this->actingAsUser($noPermission);
        $this->getJson('/api/v1/leads')->assertStatus(403);
        $this->postJson('/api/v1/leads', ['company_name' => '无权创建'])->assertStatus(403);

        // 仅有查看权限不能转化
        $viewer = $this->makeUserWithPermissions($f['tenant'], ['leads.view'], [
            'name' => '只读', 'department_id' => $f['sales']->id, 'data_scope' => DataScope::Company,
        ]);
        $lead = $this->makeLead($f['tenant'], ['department_id' => $f['sales']->id]);
        $this->actingAsUser($viewer);
        $this->getJson('/api/v1/leads')->assertOk();
        $this->postJson("/api/v1/leads/{$lead->id}/convert")->assertStatus(403);
    }
}
