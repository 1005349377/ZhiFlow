<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Role\StoreRoleRequest;
use App\Http\Requests\Role\UpdateRoleRequest;
use App\Http\Resources\RoleResource;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleController extends Controller
{
    public function index(): JsonResponse
    {
        $tenantId = app(TenantContext::class)->id();

        $roles = Role::query()
            ->where('tenant_id', $tenantId)
            ->with('permissions')
            ->orderBy('id')
            ->get();

        $userCounts = DB::table('model_has_roles')
            ->where('tenant_id', $tenantId)
            ->selectRaw('role_id, COUNT(*) as aggregate')
            ->groupBy('role_id')
            ->pluck('aggregate', 'role_id');

        foreach ($roles as $role) {
            $role->setAttribute('users_count', (int) ($userCounts[$role->id] ?? 0));
        }

        return ApiResponse::success(RoleResource::collection($roles));
    }

    public function store(StoreRoleRequest $request): JsonResponse
    {
        $tenantId = app(TenantContext::class)->id();
        $data = $request->validated();

        $role = Role::query()->create([
            'name' => $data['name'],
            'guard_name' => 'web',
            'tenant_id' => $tenantId,
        ]);

        $role->syncPermissions($data['permissions'] ?? []);

        AuditLogger::log('role.created', $role, null, [
            'name' => $role->name,
            'permissions' => $role->permissions()->pluck('name')->all(),
        ]);

        $role->load('permissions')->setAttribute('users_count', 0);

        return ApiResponse::success(new RoleResource($role), '创建成功', [], 201);
    }

    public function update(UpdateRoleRequest $request, int $role): JsonResponse
    {
        $model = $this->findRole($role);
        $data = $request->validated();

        $before = [
            'name' => $model->name,
            'permissions' => $model->permissions()->pluck('name')->all(),
        ];

        $model->update(['name' => $data['name']]);

        if (array_key_exists('permissions', $data)) {
            $model->syncPermissions($data['permissions'] ?? []);
        }

        $model->load('permissions');
        $after = [
            'name' => $model->name,
            'permissions' => $model->permissions->pluck('name')->all(),
        ];

        AuditLogger::log('role.updated', $model, $before, $after);

        $usersCount = DB::table('model_has_roles')
            ->where('tenant_id', $model->tenant_id)
            ->where('role_id', $model->id)
            ->count();
        $model->setAttribute('users_count', $usersCount);

        return ApiResponse::success(new RoleResource($model), '更新成功');
    }

    public function destroy(int $role): JsonResponse
    {
        $model = $this->findRole($role);

        $protectedRoles = config('permissions.protected_roles', []);
        if (in_array($model->name, $protectedRoles, true)) {
            return ApiResponse::error('系统预置角色不允许删除', 'ROLE_PROTECTED', 422);
        }

        $usersCount = DB::table('model_has_roles')
            ->where('tenant_id', $model->tenant_id)
            ->where('role_id', $model->id)
            ->count();

        if ($usersCount > 0) {
            return ApiResponse::error('该角色下仍有员工，无法删除', 'ROLE_IN_USE', 422);
        }

        $snapshot = [
            'name' => $model->name,
            'permissions' => $model->permissions()->pluck('name')->all(),
        ];

        $model->delete();

        AuditLogger::log('role.deleted', null, $snapshot, null, null, app(TenantContext::class)->id());

        return ApiResponse::success(null, '删除成功');
    }

    private function findRole(int $id): Role
    {
        $tenantId = app(TenantContext::class)->id();

        return Role::query()
            ->where('tenant_id', $tenantId)
            ->where('id', $id)
            ->firstOrFail();
    }
}
