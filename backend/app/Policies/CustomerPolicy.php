<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function view(User $user, Customer $customer): bool
    {
        return $this->accessible($user, $customer);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->accessible($user, $customer);
    }

    public function changeStatus(User $user, Customer $customer): bool
    {
        return $this->accessible($user, $customer);
    }

    /**
     * 当前用户是否在数据范围内可访问该客户
     */
    public function accessible(User $user, Customer $customer): bool
    {
        if ((int) $customer->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        return Customer::query()
            ->visibleTo($user)
            ->whereKey($customer->getKey())
            ->exists();
    }
}
