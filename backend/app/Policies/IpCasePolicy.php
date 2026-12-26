<?php

namespace App\Policies;

use App\Models\IpCase;
use App\Models\User;

class IpCasePolicy
{
    public function view(User $user, IpCase $ipCase): bool
    {
        return $this->accessible($user, $ipCase);
    }

    public function update(User $user, IpCase $ipCase): bool
    {
        return $this->accessible($user, $ipCase);
    }

    public function changeStatus(User $user, IpCase $ipCase): bool
    {
        return $this->accessible($user, $ipCase);
    }

    public function manageEvents(User $user, IpCase $ipCase): bool
    {
        return $this->accessible($user, $ipCase);
    }

    public function manageAttachments(User $user, IpCase $ipCase): bool
    {
        return $this->accessible($user, $ipCase);
    }

    private function accessible(User $user, IpCase $ipCase): bool
    {
        if ((int) $ipCase->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        return IpCase::query()
            ->visibleTo($user)
            ->whereKey($ipCase->getKey())
            ->exists();
    }
}
