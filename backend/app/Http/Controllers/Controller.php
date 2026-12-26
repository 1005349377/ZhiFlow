<?php

namespace App\Http\Controllers;

use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Validation\ValidatesRequests;

abstract class Controller
{
    use AuthorizesRequests, ValidatesRequests;

    /**
     * 租户边界兜底校验：跨租户访问统一返回 404，避免暴露资源是否存在
     */
    protected function ensureTenant(Model $model): void
    {
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId && (int) $model->getAttribute('tenant_id') !== $tenantId) {
            abort(404);
        }
    }
}
