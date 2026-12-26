<?php

namespace App\Policies;

use App\Models\Lead;
use App\Models\User;

class LeadPolicy
{
    public function view(User $user, Lead $lead): bool
    {
        return $this->accessible($user, $lead);
    }

    public function update(User $user, Lead $lead): bool
    {
        return $this->accessible($user, $lead);
    }

    public function assign(User $user, Lead $lead): bool
    {
        return $this->accessible($user, $lead);
    }

    public function changeStatus(User $user, Lead $lead): bool
    {
        return $this->accessible($user, $lead);
    }

    public function convert(User $user, Lead $lead): bool
    {
        return $this->accessible($user, $lead);
    }

    private function accessible(User $user, Lead $lead): bool
    {
        if ((int) $lead->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        return Lead::query()
            ->visibleToWithCreator($user)
            ->whereKey($lead->getKey())
            ->exists();
    }
}
