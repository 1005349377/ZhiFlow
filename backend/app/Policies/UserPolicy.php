<?php

namespace App\Policies;

use App\Models\User;

/**
 * 租户边界校验；功能权限由路由 can: 中间件控制
 */
class UserPolicy
{
    public function view(User $actor, User $target): bool
    {
        return $actor->tenant_id === $target->tenant_id;
    }

    public function update(User $actor, User $target): bool
    {
        return $actor->tenant_id === $target->tenant_id;
    }

    public function changeStatus(User $actor, User $target): bool
    {
        return $actor->tenant_id === $target->tenant_id;
    }
}
