<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserPermissionTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_without_permission_is_forbidden(): void
    {
        $tenant = $this->makeTenant('t1');
        $user = $this->makeUser($tenant);

        $this->actingAsUser($user);

        $this->getJson('/api/v1/users')
            ->assertStatus(403)
            ->assertJsonPath('code', 'FORBIDDEN');
    }

    public function test_user_with_permission_can_list_and_filter_users(): void
    {
        $tenant = $this->makeTenant('t1');
        $admin = $this->makeUserWithPermissions($tenant, ['users.view']);
        $this->makeUser($tenant, ['name' => '张三', 'email' => 'zhangsan@example.test']);
        $this->makeUser($tenant, ['name' => '李四', 'email' => 'lisi@example.test']);

        $this->actingAsUser($admin);

        $this->getJson('/api/v1/users')
            ->assertOk()
            ->assertJsonPath('meta.total', 3)
            ->assertJsonPath('meta.current_page', 1);

        $this->getJson('/api/v1/users?keyword=张三')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.name', '张三');
    }

    public function test_admin_can_create_update_and_disable_user_with_audit_logs(): void
    {
        $tenant = $this->makeTenant('t1');
        $admin = $this->makeUserWithPermissions($tenant, [
            'users.view', 'users.create', 'users.update', 'users.status',
        ]);
        $department = $this->makeDepartment($tenant, 'SALES');
        $role = $this->makeRole($tenant, '销售人员', ['dashboard.view']);

        $this->actingAsUser($admin);

        $createResponse = $this->postJson('/api/v1/users', [
            'name' => '新员工',
            'email' => 'new@example.test',
            'phone' => '13900000001',
            'password' => 'password123',
            'department_id' => $department->id,
            'status' => 'active',
            'data_scope' => 'self',
            'role_ids' => [$role->id],
        ]);

        $createResponse->assertStatus(201)
            ->assertJsonPath('data.name', '新员工')
            ->assertJsonPath('data.department.name', '部门 SALES')
            ->assertJsonPath('data.roles.0.name', '销售人员');

        $userId = $createResponse->json('data.id');

        $this->putJson("/api/v1/users/{$userId}", [
            'name' => '新员工改名',
            'email' => 'new@example.test',
            'phone' => '13900000001',
            'department_id' => $department->id,
            'status' => 'active',
            'data_scope' => 'department',
            'role_ids' => [],
        ])->assertOk()
            ->assertJsonPath('data.name', '新员工改名')
            ->assertJsonPath('data.data_scope', 'department')
            ->assertJsonPath('data.roles', []);

        $target = \App\Models\User::query()->withoutGlobalScope('tenant')->findOrFail($userId);
        $target->createToken('api');

        $this->patchJson("/api/v1/users/{$userId}/status", ['status' => 'disabled'])
            ->assertOk()
            ->assertJsonPath('data.status', 'disabled');

        $this->assertSame(0, $target->tokens()->count());

        $actions = AuditLog::query()
            ->where('tenant_id', $tenant->id)
            ->pluck('action')
            ->all();

        $this->assertContains('user.created', $actions);
        $this->assertContains('user.updated', $actions);
        $this->assertContains('user.status_changed', $actions);

        $createdLog = AuditLog::query()->where('action', 'user.created')->firstOrFail();
        $this->assertArrayNotHasKey('password', $createdLog->after ?? []);
    }

    public function test_admin_cannot_disable_self(): void
    {
        $tenant = $this->makeTenant('t1');
        $admin = $this->makeUserWithPermissions($tenant, ['users.status']);

        $this->actingAsUser($admin);

        $this->patchJson("/api/v1/users/{$admin->id}/status", ['status' => 'disabled'])
            ->assertStatus(422)
            ->assertJsonPath('code', 'SELF_OPERATION_NOT_ALLOWED');
    }

    public function test_user_validation_errors_return_unified_error_structure(): void
    {
        $tenant = $this->makeTenant('t1');
        $admin = $this->makeUserWithPermissions($tenant, ['users.create']);
        $this->makeUser($tenant, ['email' => 'exists@example.test']);

        $this->actingAsUser($admin);

        $this->postJson('/api/v1/users', [
            'email' => 'exists@example.test',
            'password' => '123',
            'status' => 'active',
            'data_scope' => 'self',
        ])->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'VALIDATION_ERROR')
            ->assertJsonStructure(['errors' => ['name', 'email', 'password']]);
    }

    public function test_show_user_requires_view_permission_and_same_tenant(): void
    {
        $tenant = $this->makeTenant('t1');
        $admin = $this->makeUserWithPermissions($tenant, ['users.view']);
        $target = $this->makeUser($tenant);

        $this->actingAsUser($admin);
        $this->getJson("/api/v1/users/{$target->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $target->id);

        $noPermission = $this->makeUser($tenant);
        $this->actingAsUser($noPermission);
        $this->getJson("/api/v1/users/{$target->id}")->assertStatus(403);
    }
}
