<?php

namespace App\Core\Addressbook;

use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

/**
 * The address book of the kit (Auftrag 135). The app registers AddressbookRight with its rights and defines the gates.
 */
class AddressbookServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Contact::class, ContactPolicy::class);
    }
}
