<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Support\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class OrganizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_department_tree_and_update_guard(): void
    {
        $tenant = $this->makeTenant('t1');
        $admin = $this->makeUserWithPermissions($tenant, [
            'departments.view', 'departments.create', 'departments.update',
        ]);

        $this->actingAsUser($admin);

        $hqId = $this->postJson('/api/v1/departments', [
            'name' => '总部',
            'code' => 'HQ',
            'status' => 'active',
        ])->assertStatus(201)->json('data.id');

        $salesId = $this->postJson('/api/v1/departments', [
            'name' => '销售部',
            'code' => 'SALES',
            'parent_id' => $hqId,
            'sort' => 10,
            'status' => 'active',
        ])->assertStatus(201)->json('data.id');

        // 编码在租户内唯一
        $this->postJson('/api/v1/departments', [
            'name' => '重复部门',
            'code' => 'HQ',
            'status' => 'active',
        ])->assertStatus(422)->assertJsonPath('code', 'VALIDATION_ERROR');

        $tree = $this->getJson('/api/v1/departments')->assertOk()->json('data');
        $this->assertCount(1, $tree);
        $this->assertSame('HQ', $tree[0]['code']);
        $this->assertSame('SALES', $tree[0]['children'][0]['code']);

        // 不能把自己或下级设为上级部门
        $this->putJson("/api/v1/departments/{$hqId}", [
            'name' => '总部',
            'code' => 'HQ',
            'parent_id' => $salesId,
            'status' => 'active',
        ])->assertStatus(422)->assertJsonPath('code', 'DEPARTMENT_PARENT_INVALID');

        $this->putJson("/api/v1/departments/{$salesId}", [
            'name' => '销售中心',
            'code' => 'SALES',
            'parent_id' => $hqId,
            'sort' => 5,
            'status' => 'disabled',
        ])->assertOk()
            ->assertJsonPath('data.name', '销售中心')
            ->assertJsonPath('data.status', 'disabled');

        $actions = AuditLog::query()->where('tenant_id', $tenant->id)->pluck('action')->all();
        $this->assertContains('department.created', $actions);
        $this->assertContains('department.updated', $actions);
    }

    public function test_department_permission_is_required(): void
    {
        $tenant = $this->makeTenant('t1');
        $user = $this->makeUser($tenant);

        $this->actingAsUser($user);

        $this->getJson('/api/v1/departments')->assertStatus(403);
    }

    public function test_role_crud_permission_sync_and_guards(): void
    {
        $tenant = $this->makeTenant('t1');
        $admin = $this->makeUserWithPermissions($tenant, [
            'roles.view', 'roles.create', 'roles.update', 'roles.delete', 'permissions.view',
        ]);

        $this->actingAsUser($admin);

        $permissions = $this->getJson('/api/v1/permissions')->assertOk()->json('data');
        $this->assertContains('users.view', collect($permissions['permissions'])->pluck('name')->all());
        $this->assertNotEmpty($permissions['groups']);

        $roleId = $this->postJson('/api/v1/roles', [
            'name' => '测试角色',
            'permissions' => ['roles.view', 'permissions.view'],
        ])->assertStatus(201)->json('data.id');

        $this->putJson("/api/v1/roles/{$roleId}", [
            'name' => '测试角色2',
            'permissions' => ['roles.view'],
        ])->assertOk()
            ->assertJsonPath('data.name', '测试角色2')
            ->assertJsonPath('data.permissions', ['roles.view']);

        $this->deleteJson("/api/v1/roles/{$roleId}")->assertOk();

        // 预置角色不可删除
        $protected = $this->makeRole($tenant, '超级管理员', ['dashboard.view']);
        $this->deleteJson("/api/v1/roles/{$protected->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'ROLE_PROTECTED');

        // 有员工使用的角色不可删除
        $inUse = $this->makeRole($tenant, '使用中角色', ['dashboard.view']);
        $member = $this->makeUser($tenant);
        $this->grantRole($member, '使用中角色');
        $this->deleteJson("/api/v1/roles/{$inUse->id}")
            ->assertStatus(422)
            ->assertJsonPath('code', 'ROLE_IN_USE');

        $this->getJson('/api/v1/roles')
            ->assertOk()
            ->assertJsonFragment(['name' => '使用中角色']);
    }

    public function test_dictionary_and_items_sync(): void
    {
        $tenant = $this->makeTenant('t1');
        $admin = $this->makeUserWithPermissions($tenant, ['dictionaries.view', 'dictionaries.manage']);

        $this->actingAsUser($admin);

        $dictionaryId = $this->postJson('/api/v1/dictionaries', [
            'code' => 'customer_source',
            'name' => '客户来源',
            'status' => 'active',
            'remark' => '客户来源渠道',
        ])->assertStatus(201)->json('data.id');

        $this->postJson('/api/v1/dictionaries', [
            'code' => 'customer_source',
            'name' => '重复编码',
            'status' => 'active',
        ])->assertStatus(422);

        $this->putJson("/api/v1/dictionaries/{$dictionaryId}/items", [
            'items' => [
                ['value' => 'website', 'label' => '官网', 'sort' => 0],
                ['value' => 'referral', 'label' => '转介绍', 'sort' => 10],
            ],
        ])->assertOk()->assertJsonCount(2, 'data.items');

        // 再次同步：更新 referral，新增 phone，移除 website
        $this->putJson("/api/v1/dictionaries/{$dictionaryId}/items", [
            'items' => [
                ['value' => 'referral', 'label' => '客户转介绍', 'sort' => 0],
                ['value' => 'phone', 'label' => '电话咨询', 'sort' => 10, 'status' => 'active'],
            ],
        ])->assertOk()
            ->assertJsonCount(2, 'data.items')
            ->assertJsonFragment(['value' => 'referral', 'label' => '客户转介绍'])
            ->assertJsonFragment(['value' => 'phone']);

        $this->getJson('/api/v1/dictionaries?code=customer_source')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'customer_source')
            ->assertJsonCount(2, 'data.0.items');

        $actions = AuditLog::query()->where('tenant_id', $tenant->id)->pluck('action')->all();
        $this->assertContains('dictionary.created', $actions);
        $this->assertContains('dictionary.items_synced', $actions);
    }

    public function test_audit_log_list_filters_and_requires_permission(): void
    {
        $tenant = $this->makeTenant('t1');
        $admin = $this->makeUserWithPermissions($tenant, ['audit-logs.view']);
        $target = $this->makeUser($tenant, ['name' => '目标员工']);

        AuditLogger::log('user.created', $target, null, ['name' => '目标员工'], $admin, $tenant->id);
        AuditLogger::log('role.updated', null, ['name' => '旧角色'], ['name' => '新角色'], $admin, $tenant->id);

        $this->actingAsUser($admin);

        $this->getJson('/api/v1/audit-logs')
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/audit-logs?action=user.created')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.action', 'user.created')
            ->assertJsonPath('data.0.user.name', $admin->name);

        $this->getJson('/api/v1/audit-logs?keyword=role')
            ->assertOk()
            ->assertJsonPath('meta.total', 1);

        $noPermission = $this->makeUser($tenant);
        $this->actingAsUser($noPermission);
        $this->getJson('/api/v1/audit-logs')->assertStatus(403);
    }
}
