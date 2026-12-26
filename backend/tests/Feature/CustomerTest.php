<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\DataScope;
use App\Models\Customer;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = [
        'customers.view', 'customers.create', 'customers.update', 'customers.status', 'customers.assign',
        'contacts.view', 'contacts.create', 'contacts.update', 'contacts.delete',
        'customer-tags.view', 'customer-tags.manage',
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

    public function test_customer_list_and_detail_respect_data_scope(): void
    {
        $f = $this->makeFixture();
        $customerA = $this->makeCustomer($f['tenant'], [
            'name' => '客户A', 'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);
        $customerB = $this->makeCustomer($f['tenant'], [
            'name' => '客户B', 'owner_user_id' => $f['salesB']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);

        $this->getJson('/api/v1/customers')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', '客户A');

        $this->getJson("/api/v1/customers/{$customerB->id}")
            ->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');

        $this->putJson("/api/v1/customers/{$customerB->id}", [
            'name' => '越权修改', 'customer_type' => 'company',
        ])->assertStatus(403);

        $this->actingAsUser($f['manager']);

        $this->getJson('/api/v1/customers')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson("/api/v1/customers/{$customerB->id}")->assertOk();
        $this->getJson("/api/v1/customers/{$customerA->id}")->assertOk();
    }

    public function test_customer_create_generates_number_and_allows_duplicate_name(): void
    {
        $f = $this->makeFixture();
        $this->actingAsUser($f['salesA']);

        $payload = [
            'name' => '星辰科技有限公司',
            'customer_type' => 'company',
            'source' => 'website',
            'level' => 'vip',
            'phone' => '13800002210',
        ];

        $first = $this->postJson('/api/v1/customers', $payload)
            ->assertStatus(201)
            ->assertJsonPath('data.name', '星辰科技有限公司')
            ->assertJsonPath('data.owner_user_id', $f['salesA']->id)
            ->assertJsonPath('data.department_id', $f['sales']->id)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('meta.duplicate_name', false);

        $this->assertMatchesRegularExpression('/^KH-\d{4}-0001$/', $first->json('data.customer_no'));

        $second = $this->postJson('/api/v1/customers', $payload)
            ->assertStatus(201)
            ->assertJsonPath('meta.duplicate_name', true)
            ->assertJsonPath('meta.duplicate_count', 1);

        $this->assertMatchesRegularExpression('/^KH-\d{4}-0002$/', $second->json('data.customer_no'));
        $this->assertDatabaseCount('customers', 2);
        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $f['tenant']->id,
            'action' => 'customer.created',
        ]);
    }

    public function test_customer_owner_change_records_history_and_requires_permission(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'name' => '客户A', 'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);

        $this->putJson("/api/v1/customers/{$customer->id}", [
            'name' => '客户A',
            'customer_type' => 'company',
            'owner_user_id' => $f['salesB']->id,
            'department_id' => $f['sales']->id,
        ])->assertOk()->assertJsonPath('data.owner_user_id', $f['salesB']->id);

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $f['tenant']->id,
            'action' => 'customer.owner_changed',
            'subject_id' => $customer->id,
        ]);

        $this->actingAsUser($f['manager']);
        $histories = $this->getJson("/api/v1/customers/{$customer->id}")
            ->assertOk()
            ->json('data.owner_histories');

        $this->assertCount(1, $histories);
        $this->assertSame($f['salesA']->id, $histories[0]['before']['owner_user_id']);
        $this->assertSame($f['salesB']->id, $histories[0]['after']['owner_user_id']);
        $this->assertSame('销售B', $histories[0]['after']['owner_name']);

        // 无 customers.assign 权限时不能变更负责人
        $noAssign = $this->makeUserWithPermissions($f['tenant'], ['customers.view', 'customers.update'], [
            'name' => '无分配权限', 'department_id' => $f['sales']->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $ownCustomer = $this->makeCustomer($f['tenant'], [
            'name' => '客户C', 'owner_user_id' => $noAssign->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($noAssign);
        $this->putJson("/api/v1/customers/{$ownCustomer->id}", [
            'name' => '客户C',
            'customer_type' => 'company',
            'owner_user_id' => $f['salesB']->id,
        ])->assertStatus(403)->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_customer_status_change_and_validation(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['salesA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['salesA']);

        $this->patchJson("/api/v1/customers/{$customer->id}/status", ['status' => 'inactive'])
            ->assertOk()
            ->assertJsonPath('data.status', 'inactive');

        $this->assertDatabaseHas('audit_logs', [
            'tenant_id' => $f['tenant']->id,
            'action' => 'customer.status_changed',
            'subject_id' => $customer->id,
        ]);

        $this->patchJson("/api/v1/customers/{$customer->id}/status", ['status' => 'unknown'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR');
    }

    public function test_customer_cross_tenant_and_permission_guards(): void
    {
        $f = $this->makeFixture();

        $otherTenant = $this->makeTenant('t2');
        $otherCustomer = $this->makeCustomer($otherTenant, ['name' => '其他租户客户']);

        $this->actingAsUser($f['salesA']);

        $this->getJson("/api/v1/customers/{$otherCustomer->id}")
            ->assertStatus(404)
            ->assertJsonPath('code', 'NOT_FOUND');
        $this->putJson("/api/v1/customers/{$otherCustomer->id}", [
            'name' => '越权修改', 'customer_type' => 'company',
        ])->assertStatus(404);
        $this->patchJson("/api/v1/customers/{$otherCustomer->id}/status", ['status' => 'inactive'])
            ->assertStatus(404);

        $noPermission = $this->makeUser($f['tenant'], ['name' => '无权限员工']);
        $this->actingAsUser($noPermission);
        $this->getJson('/api/v1/customers')
            ->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');
    }
}
