<?php

namespace App\Policies;

use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function view(User $user, Payment $payment): bool
    {
        return $this->accessible($user, $payment);
    }

    public function void(User $user, Payment $payment): bool
    {
        return $this->accessible($user, $payment);
    }

    private function accessible(User $user, Payment $payment): bool
    {
        if ((int) $payment->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        return Payment::query()
            ->visibleTo($user)
            ->whereKey($payment->getKey())
            ->exists();
    }
}
