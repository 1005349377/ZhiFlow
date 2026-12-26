<?php

namespace Tests\Feature;

use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\DataScope;
use App\Models\Contact;
use App\Models\Customer;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactAndTagTest extends TestCase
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
        $sales = $this->makeDepartment($tenant, 'SALES');

        $userA = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售A', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);
        $userB = $this->makeUserWithPermissions($tenant, self::PERMISSIONS, [
            'name' => '销售B', 'department_id' => $sales->id, 'data_scope' => DataScope::SelfOnly,
        ]);

        return compact('tenant', 'sales', 'userA', 'userB');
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

    public function test_contact_crud_and_single_primary(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['userA']);

        $first = $this->postJson('/api/v1/contacts', [
            'customer_id' => $customer->id,
            'name' => '张三',
            'position' => '总经理',
            'phone' => '13800000001',
            'is_primary' => true,
        ])->assertStatus(201)->assertJsonPath('data.is_primary', true);

        $firstId = $first->json('data.id');

        $second = $this->postJson('/api/v1/contacts', [
            'customer_id' => $customer->id,
            'name' => '李四',
            'phone' => '13800000002',
            'is_primary' => true,
        ])->assertStatus(201)->assertJsonPath('data.is_primary', true);

        $secondId = $second->json('data.id');

        $this->assertDatabaseHas('contacts', ['id' => $firstId, 'is_primary' => false]);
        $this->assertDatabaseHas('contacts', ['id' => $secondId, 'is_primary' => true]);

        $this->putJson("/api/v1/contacts/{$secondId}", [
            'name' => '李四（更新）',
            'is_primary' => false,
        ])->assertOk()->assertJsonPath('data.name', '李四（更新）')->assertJsonPath('data.is_primary', false);

        $this->putJson("/api/v1/contacts/{$firstId}", [
            'name' => '张三',
            'is_primary' => true,
        ])->assertOk()->assertJsonPath('data.is_primary', true);

        $this->deleteJson("/api/v1/contacts/{$secondId}")->assertOk();
        $this->assertDatabaseMissing('contacts', ['id' => $secondId]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'contact.created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'contact.updated']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'contact.deleted']);
    }

    public function test_contact_respects_data_scope_and_tenant_isolation(): void
    {
        $f = $this->makeFixture();
        $customerA = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userA']->id, 'department_id' => $f['sales']->id,
        ]);
        $customerB = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userB']->id, 'department_id' => $f['sales']->id,
        ]);
        $contactB = Contact::query()->create([
            'tenant_id' => $f['tenant']->id,
            'customer_id' => $customerB->id,
            'name' => 'B客户联系人',
            'is_primary' => true,
        ]);

        $otherTenant = $this->makeTenant('t2');
        $otherCustomer = $this->makeCustomer($otherTenant, ['name' => '其他租户客户']);
        $otherContact = Contact::query()->create([
            'tenant_id' => $otherTenant->id,
            'customer_id' => $otherCustomer->id,
            'name' => '其他租户联系人',
            'is_primary' => true,
        ]);

        $this->actingAsUser($f['userA']);

        // 无权访问 B 的客户，也就不能操作其联系人
        $this->postJson('/api/v1/contacts', [
            'customer_id' => $customerB->id,
            'name' => '越权新增',
        ])->assertStatus(403);

        $this->getJson('/api/v1/contacts')->assertOk()->assertJsonPath('meta.total', 0);

        $this->putJson("/api/v1/contacts/{$contactB->id}", [
            'name' => '越权修改',
        ])->assertStatus(403);

        $this->deleteJson("/api/v1/contacts/{$contactB->id}")->assertStatus(403);

        // 跨租户返回 404
        $this->getJson("/api/v1/contacts/{$otherContact->id}")->assertStatus(404);
        $this->putJson("/api/v1/contacts/{$otherContact->id}", ['name' => '越权'])->assertStatus(404);

        // 自己客户可正常新增
        $this->postJson('/api/v1/contacts', [
            'customer_id' => $customerA->id,
            'name' => 'A客户联系人',
        ])->assertStatus(201);
    }

    public function test_customer_tag_crud_sync_and_permission(): void
    {
        $f = $this->makeFixture();
        $customer = $this->makeCustomer($f['tenant'], [
            'owner_user_id' => $f['userA']->id, 'department_id' => $f['sales']->id,
        ]);

        $this->actingAsUser($f['userA']);

        $created = $this->postJson('/api/v1/customer-tags', [
            'name' => '重点客户',
            'color' => 'warning',
            'sort' => 10,
        ])->assertStatus(201)->assertJsonPath('data.name', '重点客户');

        $tagId = $created->json('data.id');

        $this->postJson('/api/v1/customer-tags', ['name' => '重点客户'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'VALIDATION_ERROR');

        $this->getJson('/api/v1/customer-tags')
            ->assertOk()
            ->assertJsonPath('data.0.name', '重点客户')
            ->assertJsonPath('data.0.customers_count', 0);

        $this->putJson("/api/v1/customer-tags/{$tagId}", [
            'name' => 'VIP客户',
            'color' => 'danger',
            'sort' => 20,
        ])->assertOk()->assertJsonPath('data.name', 'VIP客户');

        $this->putJson("/api/v1/customers/{$customer->id}/tags", ['tag_ids' => [$tagId]])
            ->assertOk()
            ->assertJsonPath('data.tags.0.name', 'VIP客户');

        $this->assertDatabaseHas('customer_tag_relations', [
            'tenant_id' => $f['tenant']->id,
            'customer_id' => $customer->id,
            'customer_tag_id' => $tagId,
        ]);

        $this->getJson("/api/v1/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonPath('data.tags.0.id', $tagId);

        $this->deleteJson("/api/v1/customer-tags/{$tagId}")->assertOk();
        $this->assertDatabaseMissing('customer_tag_relations', ['customer_tag_id' => $tagId]);

        $this->getJson("/api/v1/customers/{$customer->id}")
            ->assertOk()
            ->assertJsonCount(0, 'data.tags');

        $noManage = $this->makeUserWithPermissions($f['tenant'], ['customer-tags.view'], [
            'name' => '仅查看标签', 'department_id' => $f['sales']->id,
        ]);
        $this->actingAsUser($noManage);
        $this->getJson('/api/v1/customer-tags')->assertOk();
        $this->postJson('/api/v1/customer-tags', ['name' => '无权创建'])->assertStatus(403);
    }
}
