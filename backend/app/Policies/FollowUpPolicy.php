<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\Opportunity;
use App\Models\User;

class FollowUpPolicy
{
    public function view(User $user, FollowUp $followUp): bool
    {
        if ((int) $followUp->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        if ($followUp->customer_id) {
            $customer = Customer::query()->withoutGlobalScope('tenant')->find($followUp->customer_id);
            if ($customer && (int) $customer->tenant_id === (int) $user->tenant_id) {
                if (Customer::query()->visibleTo($user)->whereKey($customer->id)->exists()) {
                    return true;
                }
            }
        }

        if ($followUp->lead_id) {
            $lead = Lead::query()->withoutGlobalScope('tenant')->find($followUp->lead_id);
            if ($lead && (int) $lead->tenant_id === (int) $user->tenant_id) {
                if (Lead::query()->visibleToWithCreator($user)->whereKey($lead->id)->exists()) {
                    return true;
                }
            }
        }

        if ($followUp->opportunity_id) {
            $opportunity = Opportunity::query()->withoutGlobalScope('tenant')->find($followUp->opportunity_id);
            if ($opportunity && (int) $opportunity->tenant_id === (int) $user->tenant_id) {
                if (Opportunity::query()->visibleTo($user)->whereKey($opportunity->id)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }
}
