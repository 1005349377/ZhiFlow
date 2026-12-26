<?php

namespace App\Policies;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\User;

class ContactPolicy
{
    public function view(User $user, Contact $contact): bool
    {
        return $this->accessible($user, $contact);
    }

    public function update(User $user, Contact $contact): bool
    {
        return $this->accessible($user, $contact);
    }

    public function delete(User $user, Contact $contact): bool
    {
        return $this->accessible($user, $contact);
    }

    private function accessible(User $user, Contact $contact): bool
    {
        if ((int) $contact->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        $customer = Customer::query()
            ->withoutGlobalScope('tenant')
            ->find($contact->customer_id);

        if (! $customer || (int) $customer->tenant_id !== (int) $user->tenant_id) {
            return false;
        }

        return Customer::query()
            ->visibleTo($user)
            ->whereKey($customer->getKey())
            ->exists();
    }
}
