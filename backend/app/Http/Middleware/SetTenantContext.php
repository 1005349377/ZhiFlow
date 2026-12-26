<?php

namespace App\Http\Middleware;

use App\Enums\CommonStatus;
use App\Support\ApiResponse;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * 注入当前登录用户的租户上下文与权限团队上下文
 */
class SetTenantContext
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            $this->tenantContext->clear();

            return $next($request);
        }

        if ($user->status !== CommonStatus::Active) {
            $user->currentAccessToken()?->delete();

            return ApiResponse::error('账号已停用，请联系管理员', 'ACCOUNT_DISABLED', 403);
        }

        $tenant = $user->tenant;

        if (! $tenant || $tenant->status !== 'active') {
            return ApiResponse::error('企业已停用，请联系管理员', 'TENANT_DISABLED', 403);
        }

        $this->tenantContext->set($tenant);

        // Spatie Permission 团队模式：按租户隔离角色
        app(PermissionRegistrar::class)->setPermissionsTeamId($tenant->id);

        // 确保后续权限判断使用最新租户上下文
        $user->unsetRelation('roles');
        $user->unsetRelation('permissions');

        Auth::shouldUse('sanctum');

        $response = $next($request);

        // 请求结束后清理上下文，避免常驻进程或测试之间租户串用
        $this->tenantContext->clear();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);

        return $response;
    }
}
