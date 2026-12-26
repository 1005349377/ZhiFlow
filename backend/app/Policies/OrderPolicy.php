<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $this->accessible($user, $order);
    }

    public function update(User $user, Order $order): bool
    {
        return $this->accessible($user, $order);
    }

    public function changeStatus(User $user, Order $order): bool
    {
        return $this->accessible($user, $order);
    }

    public function generateCases(User $user, Order $order): bool
    {
        return $this->accessible($user, $order);
    }

    private function accessible(User $user, Order $order): bool
    {
        if ((int) $order->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        return Order::query()
            ->visibleTo($user)
            ->whereKey($order->getKey())
            ->exists();
    }
}
