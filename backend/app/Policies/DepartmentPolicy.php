<?php

namespace App\Policies;

use App\Models\Department;
use App\Models\User;

class DepartmentPolicy
{
    public function view(User $actor, Department $department): bool
    {
        return $actor->tenant_id === $department->tenant_id;
    }

    public function update(User $actor, Department $department): bool
    {
        return $actor->tenant_id === $department->tenant_id;
    }
}
