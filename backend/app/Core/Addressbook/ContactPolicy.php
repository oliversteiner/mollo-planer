<?php

namespace App\Core\Addressbook;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Who may see and who may change contacts. The module knows two abilities and no role; which people have them says the
 * app, as gates of these names. Without a gate nobody has them.
 */
class ContactPolicy
{
    public const string VIEW = 'addressbook.view';

    public const string MANAGE = 'addressbook.manage';

    public function __construct(private readonly Gate $gate) {}

    public function viewAny(Authenticatable $user): bool
    {
        return $this->gate->forUser($user)->allows(self::VIEW);
    }

    public function view(Authenticatable $user): bool
    {
        return $this->viewAny($user);
    }

    public function create(Authenticatable $user): bool
    {
        return $this->gate->forUser($user)->allows(self::MANAGE);
    }

    public function update(Authenticatable $user): bool
    {
        return $this->create($user);
    }
}
