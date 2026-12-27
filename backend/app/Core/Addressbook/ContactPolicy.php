<?php

namespace App\Core\Addressbook;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Who may see and who may change contacts. The module knows its two rights (AddressbookRight) and no role; which people
 * have them says the app, as gates of these names. Without a gate nobody has them.
 */
class ContactPolicy
{
    public function __construct(private readonly Gate $gate) {}

    public function viewAny(Authenticatable $user): bool
    {
        return $this->gate->forUser($user)->allows(AddressbookRight::ADDRESSBOOK_VIEW->value);
    }

    public function view(Authenticatable $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(Authenticatable $user): bool
    {
        return $this->gate->forUser($user)->allows(AddressbookRight::ADDRESSBOOK_MANAGE->value);
    }

    public function update(Authenticatable $user): bool
    {
        return $this->create($user);
    }
}
