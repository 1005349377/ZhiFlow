<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class PermissionController extends Controller
{
    public function index(): JsonResponse
    {
        $groups = config('permissions.groups', []);
        $permissions = config('permissions.permissions', []);

        $items = [];
        foreach ($permissions as $name => $meta) {
            $group = $meta['group'] ?? 'other';
            $items[] = [
                'name' => $name,
                'label' => $meta['label'] ?? $name,
                'group' => $group,
                'group_label' => $groups[$group] ?? $group,
            ];
        }

        return ApiResponse::success([
            'groups' => collect($groups)->map(fn ($label, $code) => [
                'code' => $code,
                'label' => $label,
            ])->values()->all(),
            'permissions' => $items,
        ]);
    }
}
