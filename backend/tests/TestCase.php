<?php

namespace Tests;

use App\Enums\CommonStatus;
use App\Enums\DataScope;
use App\Models\Department;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        app(TenantContext::class)->clear();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
    }

    protected function tearDown(): void
    {
        app(TenantContext::class)->clear();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeTenant(string $code, array $attributes = []): Tenant
    {
        return Tenant::query()->create(array_merge([
            'name' => '租户 '.$code,
            'code' => $code,
            'status' => 'active',
            'timezone' => 'Asia/Shanghai',
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeDepartment(Tenant $tenant, string $code, ?Department $parent = null, array $attributes = []): Department
    {
        return Department::query()->create(array_merge([
            'tenant_id' => $tenant->id,
            'parent_id' => $parent?->id,
            'name' => '部门 '.$code,
            'code' => $code,
            'sort' => 0,
            'status' => 'active',
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeUser(Tenant $tenant, array $attributes = []): User
    {
        return User::query()->create(array_merge([
            'tenant_id' => $tenant->id,
            'department_id' => null,
            'name' => '用户 '.uniqid(),
            'email' => uniqid().'@example.test',
            'phone' => null,
            'password' => 'password123',
            'status' => CommonStatus::Active,
            'data_scope' => DataScope::SelfOnly,
        ], $attributes));
    }

    /**
     * @param  list<string>  $permissions
     */
    protected function makeRole(Tenant $tenant, string $name, array $permissions = []): Role
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($tenant->id);

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        $role = Role::query()->firstOrCreate([
            'name' => $name,
            'guard_name' => 'web',
            'tenant_id' => $tenant->id,
        ]);

        $role->syncPermissions($permissions);

        return $role;
    }

    protected function grantRole(User $user, string $roleName): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($user->tenant_id);
        $user->assignRole($roleName);
        $user->unsetRelation('roles');
        $user->unsetRelation('permissions');
    }

    protected function actingAsUser(User $user): void
    {
        Sanctum::actingAs($user);
    }

    /**
     * 创建一个拥有指定权限的用户
     *
     * @param  list<string>  $permissions
     * @param  array<string, mixed>  $attributes
     */
    protected function makeUserWithPermissions(Tenant $tenant, array $permissions, array $attributes = []): User
    {
        $user = $this->makeUser($tenant, $attributes);
        $role = $this->makeRole($tenant, 'role_'.uniqid(), $permissions);

        app(PermissionRegistrar::class)->setPermissionsTeamId($tenant->id);
        $user->assignRole($role);
        $user->unsetRelation('roles');
        $user->unsetRelation('permissions');

        return $user;
    }
}
