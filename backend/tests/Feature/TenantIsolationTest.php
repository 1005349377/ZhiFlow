<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: \App\Models\Tenant, 1: \App\Models\User, 2: \App\Models\Tenant}
     */
    private function prepareTwoTenants(): array
    {
        $tenantA = $this->makeTenant('tenant-a');
        $tenantB = $this->makeTenant('tenant-b');

        $adminA = $this->makeUserWithPermissions($tenantA, [
            'users.view', 'users.create', 'users.update', 'users.status',
            'departments.view', 'departments.create', 'departments.update',
            'roles.view', 'roles.create', 'roles.update', 'roles.delete',
            'dictionaries.view', 'dictionaries.manage', 'audit-logs.view',
        ], ['name' => 'A管理员', 'email' => 'admin-a@example.test']);

        $this->makeUser($tenantB, ['name' => 'B员工', 'email' => 'b@example.test']);
        $this->makeDepartment($tenantB, 'B_DEPT');
        $this->makeRole($tenantB, 'B角色', ['dashboard.view']);
        \App\Models\Dictionary::query()->create([
            'tenant_id' => $tenantB->id,
            'code' => 'b_dict',
            'name' => 'B字典',
            'status' => 'active',
        ]);
        AuditLog::query()->create([
            'tenant_id' => $tenantB->id,
            'action' => 'b.only',
            'created_at' => now(),
        ]);

        return [$tenantA, $adminA, $tenantB];
    }

    public function test_user_list_only_returns_current_tenant(): void
    {
        [$tenantA, $adminA] = $this->prepareTwoTenants();

        $this->actingAsUser($adminA);

        $response = $this->getJson('/api/v1/users')->assertOk();

        $this->assertSame(1, $response->json('meta.total'));
        $this->assertSame('A管理员', $response->json('data.0.name'));
        $this->assertSame($tenantA->id, $response->json('data.0.tenant_id'));
    }

    public function test_cross_tenant_user_and_department_access_returns_404(): void
    {
        [, $adminA, $tenantB] = $this->prepareTwoTenants();
        $userB = \App\Models\User::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->firstOrFail();
        $departmentB = \App\Models\Department::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->firstOrFail();

        $this->actingAsUser($adminA);

        $this->getJson("/api/v1/users/{$userB->id}")->assertStatus(404)->assertJsonPath('code', 'NOT_FOUND');
        $this->putJson("/api/v1/users/{$userB->id}", [
            'name' => '越权修改',
            'email' => $userB->email,
            'status' => 'active',
            'data_scope' => 'self',
        ])->assertStatus(404);

        $this->getJson('/api/v1/departments')
            ->assertOk()
            ->assertJsonMissing(['code' => 'B_DEPT']);

        $this->putJson("/api/v1/departments/{$departmentB->id}", [
            'name' => '越权修改',
            'code' => 'B_DEPT',
            'status' => 'active',
        ])->assertStatus(404);
    }

    public function test_cross_tenant_role_dictionary_and_audit_log_are_isolated(): void
    {
        [, $adminA, $tenantB] = $this->prepareTwoTenants();
        $roleB = \Spatie\Permission\Models\Role::query()->where('tenant_id', $tenantB->id)->firstOrFail();
        $dictionaryB = \App\Models\Dictionary::query()->withoutGlobalScope('tenant')->where('tenant_id', $tenantB->id)->firstOrFail();

        $this->actingAsUser($adminA);

        $this->getJson('/api/v1/roles')
            ->assertOk()
            ->assertJsonMissing(['name' => 'B角色']);

        $this->putJson("/api/v1/roles/{$roleB->id}", [
            'name' => '越权角色',
            'permissions' => [],
        ])->assertStatus(404);

        $this->deleteJson("/api/v1/roles/{$roleB->id}")->assertStatus(404);

        $this->putJson("/api/v1/dictionaries/{$dictionaryB->id}", [
            'name' => '越权字典',
            'status' => 'active',
        ])->assertStatus(404);

        $this->getJson('/api/v1/dictionaries')
            ->assertOk()
            ->assertJsonMissing(['code' => 'b_dict']);

        $this->getJson('/api/v1/audit-logs')
            ->assertOk()
            ->assertJsonPath('meta.total', 0)
            ->assertJsonMissing(['action' => 'b.only']);
    }
}
