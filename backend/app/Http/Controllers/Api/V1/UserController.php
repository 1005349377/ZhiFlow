<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CommonStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Http\Requests\User\UpdateUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::query()->with(['department', 'roles']);

        $keyword = trim((string) $request->query('keyword', ''));
        if ($keyword !== '') {
            $query->where(function ($sub) use ($keyword) {
                $sub->where('name', 'like', "%{$keyword}%")
                    ->orWhere('email', 'like', "%{$keyword}%")
                    ->orWhere('phone', 'like', "%{$keyword}%");
            });
        }

        if ($request->filled('department_id')) {
            $query->where('department_id', (int) $request->query('department_id'));
        }

        if ($request->filled('status')) {
            $query->where('status', (string) $request->query('status'));
        }

        if ($request->filled('role_id')) {
            $query->whereHas('roles', fn ($sub) => $sub->where('roles.id', (int) $request->query('role_id')));
        }

        $sortBy = (string) $request->query('sort_by', 'created_at');
        if (! in_array($sortBy, ['created_at', 'name', 'last_login_at'], true)) {
            $sortBy = 'created_at';
        }
        $sortDir = strtolower((string) $request->query('sort_dir', 'desc')) === 'asc' ? 'asc' : 'desc';

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        $paginator = $query->orderBy($sortBy, $sortDir)->orderBy('id', 'desc')->paginate($perPage);

        return ApiResponse::success(
            UserResource::collection($paginator->items()),
            '操作成功',
            ApiResponse::paginationMeta($paginator)
        );
    }

    public function show(User $user): JsonResponse
    {
        $this->ensureTenant($user);
        $this->authorize('view', $user);

        return ApiResponse::success(new UserResource($user->load(['department', 'roles'])));
    }

    public function store(StoreUserRequest $request): JsonResponse
    {
        $data = $request->validated();
        $roleIds = $data['role_ids'] ?? [];
        unset($data['role_ids']);

        $user = User::query()->create([
            ...$data,
            'tenant_id' => app(TenantContext::class)->id(),
        ]);

        $user->syncRoles($this->resolveRoles($roleIds));

        AuditLogger::log('user.created', $user, null, $this->snapshot($user));

        return ApiResponse::success(
            new UserResource($user->fresh()->load(['department', 'roles'])),
            '创建成功',
            [],
            201
        );
    }

    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $this->ensureTenant($user);
        $this->authorize('update', $user);

        $data = $request->validated();
        $roleIds = $data['role_ids'] ?? null;
        unset($data['role_ids']);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        if ($user->id === $request->user()->id && ($data['status'] ?? null) === CommonStatus::Disabled->value) {
            return ApiResponse::error('不能停用当前登录账号', 'SELF_OPERATION_NOT_ALLOWED', 422);
        }

        $before = $this->snapshot($user);

        $user->update($data);

        if ($roleIds !== null) {
            $user->syncRoles($this->resolveRoles($roleIds));
        }

        AuditLogger::log('user.updated', $user, $before, $this->snapshot($user->fresh()));

        return ApiResponse::success(
            new UserResource($user->fresh()->load(['department', 'roles'])),
            '更新成功'
        );
    }

    public function status(UpdateUserStatusRequest $request, User $user): JsonResponse
    {
        $this->ensureTenant($user);
        $this->authorize('changeStatus', $user);

        $status = CommonStatus::from($request->validated('status'));

        if ($user->id === $request->user()->id && $status === CommonStatus::Disabled) {
            return ApiResponse::error('不能停用当前登录账号', 'SELF_OPERATION_NOT_ALLOWED', 422);
        }

        $before = ['status' => $user->status?->value];

        $user->update(['status' => $status]);

        if ($status === CommonStatus::Disabled) {
            // 停用后立即失效全部登录令牌
            $user->tokens()->delete();
        }

        AuditLogger::log('user.status_changed', $user, $before, ['status' => $status->value]);

        return ApiResponse::success(
            new UserResource($user->fresh()->load(['department', 'roles'])),
            '状态已更新'
        );
    }

    /**
     * @param  array<int, int>  $roleIds
     * @return \Illuminate\Support\Collection<int, Role>
     */
    private function resolveRoles(array $roleIds)
    {
        $tenantId = app(TenantContext::class)->id();

        return Role::query()
            ->where('tenant_id', $tenantId)
            ->whereIn('id', $roleIds)
            ->get();
    }

    /**
     * 审计快照（不含敏感字段）
     *
     * @return array<string, mixed>
     */
    private function snapshot(User $user): array
    {
        $user->loadMissing('roles');

        return [
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'status' => $user->status?->value,
            'data_scope' => $user->data_scope?->value,
            'department_id' => $user->department_id,
            'roles' => $user->roles->pluck('name')->values()->all(),
        ];
    }
}
