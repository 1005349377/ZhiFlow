<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CommonStatus;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Dictionary;
use App\Models\ServiceItem;
use App\Models\User;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * 业务表单/筛选通用选项（登录即可访问，按当前租户隔离）
 */
class OptionController extends Controller
{
    public function index(): JsonResponse
    {
        $users = User::query()
            ->where('status', CommonStatus::Active->value)
            ->orderBy('id')
            ->get(['id', 'name', 'department_id']);

        $departments = Department::query()
            ->where('status', CommonStatus::Active->value)
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'name', 'parent_id']);

        $dictionaries = Dictionary::query()
            ->where('status', 'active')
            ->with(['items' => function ($query) {
                $query->where('status', 'active')->orderBy('sort')->orderBy('id');
            }])
            ->orderBy('id')
            ->get();

        $dictionaryOptions = [];
        foreach ($dictionaries as $dictionary) {
            $dictionaryOptions[$dictionary->code] = $dictionary->items->map(fn ($item) => [
                'value' => $item->value,
                'label' => $item->label,
            ])->values()->all();
        }

        $serviceItems = ServiceItem::query()
            ->where('status', CommonStatus::Active->value)
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'category', 'default_price']);

        return ApiResponse::success([
            'service_items' => $serviceItems->map(fn (ServiceItem $item) => [
                'id' => $item->id,
                'code' => $item->code,
                'name' => $item->name,
                'category' => $item->category instanceof \App\Enums\ServiceCategory
                    ? $item->category->value
                    : (string) $item->category,
                'default_price' => (string) $item->default_price,
            ])->values()->all(),
            'users' => $users->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'department_id' => $user->department_id,
            ])->values()->all(),
            'departments' => $departments->map(fn (Department $department) => [
                'id' => $department->id,
                'name' => $department->name,
                'parent_id' => $department->parent_id,
            ])->values()->all(),
            'dictionaries' => $dictionaryOptions,
        ]);
    }
}
