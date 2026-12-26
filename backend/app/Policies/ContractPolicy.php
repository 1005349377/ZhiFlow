<?php

namespace App\Policies;

use App\Models\Contract;
use App\Models\User;

class ContractPolicy
{
    public function view(User $user, Contract $contract): bool
    {
        return $this->accessible($user, $contract);
    }

    public function update(User $user, Contract $contract): bool
    {
        return $this->accessible($user, $contract);
    }

    public function changeStatus(User $user, Contract $contract): bool
    {
        return $this->accessible($user, $contract);
    }

    public function manageAttachments(User $user, Contract $contract): bool
    {
        return $this->accessible($user, $contract);
    }

    private function accessible(User $user, Contract $contract): bool
    {
        if ((int) $contract->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        return Contract::query()
            ->visibleTo($user)
            ->whereKey($contract->getKey())
            ->exists();
    }
}
