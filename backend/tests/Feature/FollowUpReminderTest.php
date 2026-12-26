<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\DataScope;
use App\Enums\OpportunityStatus;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\Opportunity;
use App\Models\OpportunityStage;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FollowUpReminderTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'customers.view', 'customers.create', 'customers.update', 'customers.status', 'customers.assign',
        'contacts.view', 'contacts.create', 'contacts.update', 'contacts.delete',
        'leads.view', 'leads.create', 'leads.update', 'leads.assign', 'leads.status', 'leads.convert',
        'opportunities.view', 'opportunities.create', 'opportunities.update', 'opportunities.stage',
        'opportunity-stages.view',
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

    public function test_follow_up_reminders_overdue_upcoming_days_and_superseded(): void
    {
        $f = $this->makeFixture();
        $customerA = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userA']->id, 'department_id' => $f['sales']->id,
        ]);
        $customerB = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userA']->id, 'department_id' => $f['sales']->id,
        ]);
        $customerC = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['userA']);

        $this->postJson('/api/v1/follow-ups', [
            'customer_id' => $customerA->id,
            'type' => 'call',
            'content' => '已逾期跟进',
            'next_follow_at' => now()->subDay()->toDateTimeString(),
        ])->assertStatus(201);

        $this->postJson('/api/v1/follow-ups', [
            'customer_id' => $customerB->id,
            'type' => 'visit',
            'content' => '三天后跟进',
            'next_follow_at' => now()->addDays(3)->toDateTimeString(),
        ])->assertStatus(201);

        $this->postJson('/api/v1/follow-ups', [
            'customer_id' => $customerC->id,
            'type' => 'wechat',
            'content' => '二十天后跟进',
            'next_follow_at' => now()->addDays(20)->toDateTimeString(),
        ])->assertStatus(201);

        $week = $this->getJson('/api/v1/follow-up-reminders?days=7')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.overdue', 1)
            ->assertJsonPath('meta.upcoming', 1)
            ->assertJsonPath('meta.days', 7)
            ->assertJsonPath('data.0.reminder_status', 'overdue')
            ->assertJsonPath('data.1.reminder_status', 'upcoming');

        $this->assertSame($customerA->id, $week->json('data.0.customer_id'));
        $this->assertSame($customerB->id, $week->json('data.1.customer_id'));

        $this->getJson('/api/v1/follow-up-reminders?days=30')
            ->assertOk()
            ->assertJsonPath('meta.total', 3);

        // 新增跟进后，旧提醒被最新跟进取代
        $this->postJson('/api/v1/follow-ups', [
            'customer_id' => $customerA->id,
            'type' => 'call',
            'content' => '已完成回访',
        ])->assertStatus(201);

        $this->getJson('/api/v1/follow-up-reminders?days=7')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.overdue', 0)
            ->assertJsonPath('data.0.customer_id', $customerB->id);

        // 最新跟进带下次跟进时间时，以最新记录为准
        $this->postJson('/api/v1/follow-ups', [
            'customer_id' => $customerB->id,
            'type' => 'call',
            'content' => '调整到五天后',
            'next_follow_at' => now()->addDays(5)->toDateTimeString(),
        ])->assertStatus(201);

        $this->getJson('/api/v1/follow-up-reminders?days=7')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.content', '调整到五天后');

        // 数据范围：销售B 看不到销售A 客户的提醒
        $this->actingAsUser($f['userB']);
        $this->getJson('/api/v1/follow-up-reminders?days=7')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->actingAsUser($f['manager']);
        $this->getJson('/api/v1/follow-up-reminders?days=7')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);
    }

    public function test_follow_up_with_opportunity_derives_customer_and_validates_contact(): void
    {
        $f = $this->makeFixture();
        OpportunityStage::query()->create([
            'tenant_id' => $f['tenant']->id,
            'code' => 'initial',
            'name' => '初步接洽',
            'sort' => 0,
            'is_won' => false,
            'is_lost' => false,
            'status' => 'active',
        ]);

        $customerA = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userA']->id, 'department_id' => $f['sales']->id,
        ]);
        $customerB = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userB']->id, 'department_id' => $f['sales']->id,
        ]);
        $contactA = Contact::query()->create([
            'tenant_id' => $f['tenant']->id,
            'customer_id' => $customerA->id,
            'name' => '联系人A',
        ]);
        $contactB = Contact::query()->create([
            'tenant_id' => $f['tenant']->id,
            'customer_id' => $customerB->id,
            'name' => '联系人B',
        ]);
        $opportunity = $this->makeOpportunity($f['tenant'], $customerA, [
            'owner_user_id' => $f['userA']->id,
            'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['userA']);

        $created = $this->postJson('/api/v1/follow-ups', [
            'opportunity_id' => $opportunity->id,
            'type' => 'visit',
            'content' => '商机方案沟通',
            'next_follow_at' => now()->addDays(2)->toDateTimeString(),
        ])->assertStatus(201)
            ->assertJsonPath('data.opportunity_id', $opportunity->id)
            ->assertJsonPath('data.customer_id', $customerA->id)
            ->assertJsonPath('data.opportunity.name', $opportunity->name);

        $this->assertDatabaseHas('audit_logs', ['action' => 'follow_up.created', 'subject_id' => $created->json('data.id')]);

        // 商机 + 联系人（自动推导客户）
        $this->postJson('/api/v1/follow-ups', [
            'opportunity_id' => $opportunity->id,
            'contact_id' => $contactA->id,
            'type' => 'call',
            'content' => '联系联系人',
            'next_follow_at' => now()->addDays(2)->toDateTimeString(),
        ])->assertStatus(201)
            ->assertJsonPath('data.customer_id', $customerA->id)
            ->assertJsonPath('data.contact.name', '联系人A');

        // 商机与客户不一致
        $this->postJson('/api/v1/follow-ups', [
            'opportunity_id' => $opportunity->id,
            'customer_id' => $customerB->id,
            'type' => 'call',
            'content' => '客户不一致',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        // 联系人不属于商机客户
        $this->postJson('/api/v1/follow-ups', [
            'opportunity_id' => $opportunity->id,
            'contact_id' => $contactB->id,
            'type' => 'call',
            'content' => '联系人不匹配',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        // 提醒列表包含商机跟进提醒
        $this->getJson('/api/v1/follow-up-reminders?days=7')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.opportunity_id', $opportunity->id)
            ->assertJsonPath('data.0.reminder_status', 'upcoming');

        // 无权访问商机
        $this->actingAsUser($f['userB']);
        $this->postJson('/api/v1/follow-ups', [
            'opportunity_id' => $opportunity->id,
            'type' => 'call',
            'content' => '越权跟进',
        ])->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');

        $this->getJson('/api/v1/follow-up-reminders?days=7')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson("/api/v1/follow-ups/{$created->json('data.id')}")->assertStatus(403);

        // 跨租户跟进 404
        $otherTenant = $this->makeTenant('t2');
        $otherCustomer = $this->makeCustomer($otherTenant, ['name' => '其他租户客户']);
        $otherFollowUp = FollowUp::query()->create([
            'tenant_id' => $otherTenant->id,
            'customer_id' => $otherCustomer->id,
            'user_id' => $f['userA']->id,
            'type' => 'call',
            'content' => '其他租户跟进',
            'next_follow_at' => now()->addDay(),
        ]);

        $this->actingAsUser($f['userA']);
        $this->getJson("/api/v1/follow-ups/{$otherFollowUp->id}")->assertStatus(404);
    }

    public function test_follow_up_reminder_requires_permission(): void
    {
        $f = $this->makeFixture();
        $noPermission = $this->makeUser($f['tenant'], [
            'name' => '无权限员工', 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($noPermission);
        $this->getJson('/api/v1/follow-up-reminders')->assertStatus(403);
    }
}
