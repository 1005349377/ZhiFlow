<?php

namespace App\Models\Concerns;

use App\Models\User;
use App\Services\DataScopeService;
use Illuminate\Database\Eloquent\Builder;

/**
 * 数据范围过滤（业务模型使用，需包含 owner_user_id、department_id 字段）
 */
trait ScopesByDataScope
{
    public function scopeVisibleTo(
        Builder $query,
        User $user,
        string $ownerColumn = 'owner_user_id',
        string $departmentColumn = 'department_id'
    ): Builder {
        $service = app(DataScopeService::class);
        $userIds = $service->visibleUserIds($user);

        // null 表示全公司可见
        if ($userIds === null) {
            return $query;
        }

        $departmentIds = $service->visibleDepartmentIds($user) ?? [];
        $table = $query->getModel()->getTable();

        return $query->where(function (Builder $sub) use ($userIds, $departmentIds, $table, $ownerColumn, $departmentColumn) {
            if ($userIds !== []) {
                $sub->whereIn($table.'.'.$ownerColumn, $userIds);
            }
            if ($departmentIds !== []) {
                $userIds !== []
                    ? $sub->orWhereIn($table.'.'.$departmentColumn, $departmentIds)
                    : $sub->whereIn($table.'.'.$departmentColumn, $departmentIds);
            }
        });
    }
}
