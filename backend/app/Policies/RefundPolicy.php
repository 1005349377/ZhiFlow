<?php

namespace App\Policies;

use App\Models\Refund;
use App\Models\User;

class RefundPolicy
{
    public function view(User $user, Refund $refund): bool
    {
        return $this->accessible($user, $refund);
    }

    public function approve(User $user, Refund $refund): bool
    {
        return $this->accessible($user, $refund);
    }

    public function pay(User $user, Refund $refund): bool
    {
        return $this->accessible($user, $refund);
    }

    private function accessible(User $user, Refund $refund): bool
    {
        if ((int) $refund->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        return Refund::query()
            ->visibleTo($user)
            ->whereKey($refund->getKey())
            ->exists();
    }
}
