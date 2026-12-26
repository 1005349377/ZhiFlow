<?php

namespace App\Services;

use App\Enums\DataScope;
use App\Models\User;

/**
 * 数据范围解析
 *
 * 口径（详见 docs/permissions/PERMISSIONS.md）：
 * - self：仅本人
 * - self_and_subordinates：本人 + 本部门及下级部门全部人员
 * - department：本部门全部人员
 * - company：全公司（租户内）
 */
class DataScopeService
{
    public function __construct(private readonly DepartmentService $departmentService) {}

    /**
     * 数据范围内可见的用户 ID；返回 null 表示租户内全部可见
     *
     * @return array<int, int>|null
     */
    public function visibleUserIds(User $user): ?array
    {
        $scope = $user->data_scope instanceof DataScope
            ? $user->data_scope
            : DataScope::from((string) $user->data_scope);

        if ($scope === DataScope::Company) {
            return null;
        }

        if ($scope === DataScope::SelfOnly) {
            return [$user->id];
        }

        $departmentIds = $this->resolveDepartmentIds($user, $scope);

        $query = User::withoutGlobalScope('tenant')
            ->where('tenant_id', $user->tenant_id)
            ->where(function ($sub) use ($user, $departmentIds) {
                $sub->where('id', $user->id);
                if ($departmentIds !== []) {
                    $sub->orWhereIn('department_id', $departmentIds);
                }
            });

        return $query->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * 数据范围内可见的部门 ID；返回 null 表示租户内全部部门可见，空数组表示无部门维度可见
     *
     * @return array<int, int>|null
     */
    public function visibleDepartmentIds(User $user): ?array
    {
        $scope = $user->data_scope instanceof DataScope
            ? $user->data_scope
            : DataScope::from((string) $user->data_scope);

        return match ($scope) {
            DataScope::Company => null,
            DataScope::SelfOnly => [],
            DataScope::Department => $user->department_id ? [$user->department_id] : [],
            DataScope::SelfAndSubordinates => $this->departmentService->descendantIds($user->department_id, $user->tenant_id),
        };
    }

    /**
     * @return array<int, int>
     */
    private function resolveDepartmentIds(User $user, DataScope $scope): array
    {
        if ($scope === DataScope::Department) {
            return $user->department_id ? [$user->department_id] : [];
        }

        return $this->departmentService->descendantIds($user->department_id, $user->tenant_id);
    }
}
