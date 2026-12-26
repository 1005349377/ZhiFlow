<?php

namespace App\Services;

use App\Models\Department;
use Illuminate\Support\Collection;

class DepartmentService
{
    /**
     * 构建部门树
     *
     * @param  Collection<int, Department>  $departments
     * @param  (callable(Department): array<string, mixed>)|null  $transform
     * @return array<int, array<string, mixed>>
     */
    public function buildTree(Collection $departments, ?int $parentId = null, ?callable $transform = null): array
    {
        return $departments
            ->where('parent_id', $parentId)
            ->sortBy([['sort', 'asc'], ['id', 'asc']])
            ->values()
            ->map(function (Department $department) use ($departments, $transform) {
                $data = $transform ? $transform($department) : $department->toArray();
                $data['children'] = $this->buildTree($departments, $department->id, $transform);

                return $data;
            })
            ->all();
    }

    /**
     * 获取某部门及其全部下级部门 ID（含自身）；$departmentId 为空返回空数组
     *
     * @return array<int, int>
     */
    public function descendantIds(?int $departmentId, int $tenantId): array
    {
        if (! $departmentId) {
            return [];
        }

        $all = Department::withoutGlobalScope('tenant')
            ->where('tenant_id', $tenantId)
            ->get(['id', 'parent_id']);

        $childrenByParent = [];
        foreach ($all as $department) {
            $childrenByParent[$department->parent_id ?? 0][] = $department->id;
        }

        $result = [];
        $queue = [$departmentId];
        while ($queue !== []) {
            $current = array_shift($queue);
            if (in_array($current, $result, true)) {
                continue;
            }
            $result[] = $current;
            foreach ($childrenByParent[$current] ?? [] as $childId) {
                $queue[] = $childId;
            }
        }

        return $result;
    }
}
