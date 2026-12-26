<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\DataScope;
use App\Enums\LeadStatus;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FollowUpTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'customers.view', 'customers.create', 'customers.update', 'customers.status', 'customers.assign',
        'contacts.view', 'contacts.create', 'contacts.update', 'contacts.delete',
        'customer-tags.view',
        'leads.view', 'leads.create', 'leads.update', 'leads.assign', 'leads.status', 'leads.convert',
        'follow-ups.view', 'follow-ups.create',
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
        $userA = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售A', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $userB = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售B', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);

        return compact('tenant', 'sales', 'manager', 'userA', 'userB');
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
    private function makeLead(Tenant $tenant, array $attributes = []): Lead
    {
        return Lead::query()->create(array_merge([
            'tenant_id' => $tenant->id,
            'lead_no' => 'XS-'.uniqid(),
            'company_name' => '线索 '.uniqid(),
            'status' => LeadStatus::Assigned,
        ], $attributes));
    }

    public function test_follow_up_create_validation_and_relations(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userA']->id, 'department_id' => $f['sales']->id,
        ]);
        $contact = Contact::query()->create([
            'tenant_id' => $f['tenant']->id,
            'customer_id' => $customer->id,
            'name' => '联系人甲',
            'is_primary' => true,
        ]);
        $otherCustomer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userA']->id, 'department_id' => $f['sales']->id,
        ]);
        $otherContact = Contact::query()->create([
            'tenant_id' => $f['tenant']->id,
            'customer_id' => $otherCustomer->id,
            'name' => '联系人乙',
        ]);

        $this->actingAsUser($f['userA']);

        $this->postJson('/api/v1/follow-ups', [
            'type' => 'call',
            'content' => '未关联任何对象',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->postJson('/api/v1/follow-ups', [
            'customer_id' => $customer->id,
            'contact_id' => $otherContact->id,
            'type' => 'call',
            'content' => '联系人不属于该客户',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->postJson('/api/v1/follow-ups', [
            'contact_id' => $contact->id,
            'type' => 'call',
            'content' => '只有联系人没有客户',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $created = $this->postJson('/api/v1/follow-ups', [
            'customer_id' => $customer->id,
            'contact_id' => $contact->id,
            'type' => 'call',
            'content' => '确认 2027 年度商标续展需求',
            'next_follow_at' => '2026-12-30',
            'result' => '有意向',
        ])->assertStatus(201)
            ->assertJsonPath('data.customer_id', $customer->id)
            ->assertJsonPath('data.contact_id', $contact->id)
            ->assertJsonPath('data.user_id', $f['userA']->id)
            ->assertJsonPath('data.type', 'call')
            ->assertJsonPath('data.result', '有意向');

        $this->assertNotNull($created->json('data.next_follow_at'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'follow_up.created',
            'subject_id' => $created->json('data.id'),
        ]);

        // 线索跟进
        $lead = $this->makeLead($f['tenant'], [
            'owner_user_id' => $f['userA']->id,
            'department_id' => $f['sales']->id,
            'created_by' => $f['userA']->id,
        ]);

        $this->postJson('/api/v1/follow-ups', [
            'lead_id' => $lead->id,
            'type' => 'wechat',
            'content' => '添加微信并发送资料',
        ])->assertStatus(201)->assertJsonPath('data.lead_id', $lead->id);
    }

    public function test_follow_up_respects_data_scope_and_tenant_isolation(): void
    {
        $f = $this->makeFixture();
        $customerA = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userA']->id, 'department_id' => $f['sales']->id,
        ]);
        $customerB = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userB']->id, 'department_id' => $f['sales']->id,
        ]);

        $followUpA = FollowUp::query()->create([
            'tenant_id' => $f['tenant']->id,
            'customer_id' => $customerA->id,
            'user_id' => $f['userA']->id,
            'type' => 'call',
            'content' => 'A 的跟进',
        ]);
        $followUpB = FollowUp::query()->create([
            'tenant_id' => $f['tenant']->id,
            'customer_id' => $customerB->id,
            'user_id' => $f['userB']->id,
            'type' => 'visit',
            'content' => 'B 的跟进',
        ]);

        $this->actingAsUser($f['userA']);

        // 不能为无权访问的客户新增跟进
        $this->postJson('/api/v1/follow-ups', [
            'customer_id' => $customerB->id,
            'type' => 'call',
            'content' => '越权新增',
        ])->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');

        // 列表只返回可见客户的跟进
        $this->getJson('/api/v1/follow-ups')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $followUpA->id);

        $this->getJson("/api/v1/follow-ups/{$followUpB->id}")
            ->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->getJson("/api/v1/follow-ups/{$followUpA->id}")->assertOk();

        // 经理可查看下属全部跟进
        $this->actingAsUser($f['manager']);
        $this->getJson('/api/v1/follow-ups')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        // 跨租户返回 404
        $otherTenant = $this->makeTenant('t2');
        $otherCustomer = $this->makeCustomer($otherTenant, ['name' => '其他租户客户']);
        $otherFollowUp = FollowUp::query()->create([
            'tenant_id' => $otherTenant->id,
            'customer_id' => $otherCustomer->id,
            'user_id' => $f['userA']->id,
            'type' => 'call',
            'content' => '其他租户跟进',
        ]);

        $this->actingAsUser($f['userA']);
        $this->getJson("/api/v1/follow-ups/{$otherFollowUp->id}")->assertStatus(404);
        $this->postJson('/api/v1/follow-ups', [
            'customer_id' => $otherCustomer->id,
            'type' => 'call',
            'content' => '跨租户客户',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_follow_up_requires_permission(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userA']->id, 'department_id' => $f['sales']->id,
        ]);

        $noPermission = $this->makeUser($f['tenant'], [
            'name' => '无权限员工', 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($noPermission);
        $this->getJson('/api/v1/follow-ups')->assertStatus(403);
        $this->postJson('/api/v1/follow-ups', [
            'customer_id' => $customer->id,
            'type' => 'call',
            'content' => '无权创建',
        ])->assertStatus(403);
    }
}
