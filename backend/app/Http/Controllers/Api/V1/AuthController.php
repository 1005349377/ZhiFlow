<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CommonStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\MenuBuilder;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

class AuthController extends Controller
{
    public function __construct(private readonly MenuBuilder $menuBuilder) {}

    public function login(LoginRequest $request): JsonResponse
    {
        $data = $request->validated();
        $tenantId = null;

        if (! empty($data['tenant_code'])) {
            $tenant = Tenant::query()->where('code', $data['tenant_code'])->first();
            if (! $tenant) {
                return ApiResponse::error('账号或密码错误', 'INVALID_CREDENTIALS', 401);
            }
            $tenantId = $tenant->id;
        }

        $account = $data['account'];

        $user = User::query()
            ->withoutGlobalScope('tenant')
            ->where(function ($query) use ($account) {
                $query->where('email', $account)->orWhere('phone', $account);
            })
            ->when($tenantId, fn ($query) => $query->where('tenant_id', $tenantId))
            ->first();

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            AuditLogger::log('auth.login_failed', null, null, ['account' => $account], null, $user?->tenant_id);

            return ApiResponse::error('账号或密码错误', 'INVALID_CREDENTIALS', 401);
        }

        if ($user->status !== CommonStatus::Active) {
            return ApiResponse::error('账号已停用，请联系管理员', 'ACCOUNT_DISABLED', 403);
        }

        $tenant = $user->tenant;
        if (! $tenant || $tenant->status !== 'active') {
            return ApiResponse::error('企业已停用，请联系管理员', 'TENANT_DISABLED', 403);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $user->createToken('api')->plainTextToken;

        $this->applyTenantContext($user);
        AuditLogger::log('auth.login', $user, null, null, $user, $user->tenant_id);

        return ApiResponse::success(
            $this->authPayload($user, $token),
            '登录成功'
        );
    }

    public function me(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return ApiResponse::success($this->authPayload($user, null));
    }

    public function logout(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        AuditLogger::log('auth.logout', $user, null, null, $user, $user->tenant_id);

        $user->currentAccessToken()?->delete();

        return ApiResponse::success(null, '已退出登录');
    }

    /**
     * 设置租户上下文与 Spatie 团队上下文
     */
    private function applyTenantContext(User $user): void
    {
        app(TenantContext::class)->set($user->tenant);
        app(PermissionRegistrar::class)->setPermissionsTeamId($user->tenant_id);
        $user->unsetRelation('roles');
        $user->unsetRelation('permissions');
    }

    /**
     * @return array<string, mixed>
     */
    private function authPayload(User $user, ?string $token): array
    {
        $user->loadMissing(['department', 'roles', 'tenant']);

        $payload = [
            'token' => $token,
            'token_type' => $token ? 'Bearer' : null,
            'user' => (new UserResource($user))->resolve(),
            'roles' => $user->roles->pluck('name')->values()->all(),
            'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
            'menus' => $this->menuBuilder->forUser($user),
        ];

        if ($token === null) {
            unset($payload['token'], $payload['token_type']);
        }

        return $payload;
    }
}
