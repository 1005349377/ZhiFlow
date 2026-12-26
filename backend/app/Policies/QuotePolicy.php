<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\Opportunity;
use App\Models\Quote;
use App\Models\User;

class QuotePolicy
{
    public function view(User $user, Quote $quote): bool
    {
        return $this->accessible($user, $quote);
    }

    public function update(User $user, Quote $quote): bool
    {
        return $this->accessible($user, $quote);
    }

    public function changeStatus(User $user, Quote $quote): bool
    {
        return $this->accessible($user, $quote);
    }

    private function accessible(User $user, Quote $quote): bool
    {
        if ((int) $quote->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        if ($quote->customer_id) {
            $customer = Customer::query()->withoutGlobalScope('tenant')->find($quote->customer_id);
            if ($customer && (int) $customer->tenant_id === (int) $user->tenant_id) {
                if (Customer::query()->visibleTo($user)->whereKey($customer->id)->exists()) {
                    return true;
                }
            }
        }

        if ($quote->opportunity_id) {
            $opportunity = Opportunity::query()->withoutGlobalScope('tenant')->find($quote->opportunity_id);
            if ($opportunity && (int) $opportunity->tenant_id === (int) $user->tenant_id) {
                if (Opportunity::query()->visibleTo($user)->whereKey($opportunity->id)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }
}
