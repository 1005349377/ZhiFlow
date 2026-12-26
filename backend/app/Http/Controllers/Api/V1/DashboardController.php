<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Dictionary;
use App\Models\User;
use App\Support\ApiResponse;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Spatie\Permission\Models\Role;

class DashboardController extends Controller
{
    public function summary(): JsonResponse
    {
        $tenantId = app(TenantContext::class)->id();

        return ApiResponse::success([
            'users_count' => User::query()->count(),
            'departments_count' => Department::query()->count(),
            'roles_count' => Role::query()->where('tenant_id', $tenantId)->count(),
            'dictionaries_count' => Dictionary::query()->count(),
        ]);
    }
}
