<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * No login for a deactivated account (Auftrag 111), however it was tried: password, second factor, passkey, "remember
 * me". Every way ends in the session guard's login(), which fires this event (see RefuseAgentLogin). The answer is the
 * one of a wrong password, so it reveals nothing about the account.
 */
class RefuseDeactivatedLogin
{
    public function handle(Login $event): void
    {
        if ($event->user instanceof User && $event->user->isDeactivated()) {
            Auth::guard($event->guard)->logout();

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }
    }
}
