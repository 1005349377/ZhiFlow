<?php

namespace App\Policies;

use App\Models\Opportunity;
use App\Models\User;

class OpportunityPolicy
{
    public function view(User $user, Opportunity $opportunity): bool
    {
        return $this->accessible($user, $opportunity);
    }

    public function update(User $user, Opportunity $opportunity): bool
    {
        return $this->accessible($user, $opportunity);
    }

    public function changeStage(User $user, Opportunity $opportunity): bool
    {
        return $this->accessible($user, $opportunity);
    }

    private function accessible(User $user, Opportunity $opportunity): bool
    {
        if ((int) $opportunity->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        return Opportunity::query()
            ->visibleTo($user)
            ->whereKey($opportunity->getKey())
            ->exists();
    }
}
