<?php

namespace App\Services;

use App\Core\LocaleCode;
use App\Enums\UserActivity;
use App\Models\Role;
use App\Models\User;
use App\Notifications\UserInvited;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use LogicException;

/**
 * Creates users without a known password and invites them by mail to set
 * their own (link valid 7 days, broker "invitations"). Used by the
 * createUser mutation and by app:create-admin.
 */
class UserInvitation
{
    /**
     * Create the user with a random password nobody knows and send the
     * invitation in the given language.
     */
    public function invite(string $name, string $email, ?Role $role, LocaleCode $locale, ?UserActivity $activity = null): User
    {
        return DB::transaction(function () use ($name, $email, $role, $locale, $activity): User {
            $user = $this->create($name, $email, $role, Str::password(64), $activity, $locale);

            $token = $this->broker()->createToken($user);
            $user->notify((new UserInvited($token))->locale($locale->value));

            return $user;
        });
    }

    /**
     * Create the user with a password chosen right away (no mail). Created by
     * an admin, so the account is verified and approved at once (unless $verified is false).
     */
    public function create(string $name, string $email, ?Role $role, string $password, ?UserActivity $activity = null, ?LocaleCode $locale = null, bool $verified = true): User
    {
        $user = User::create([
            'name' => $name,
            'email' => $email,
            'role' => $role,
            'activity' => $activity,
            'password' => $password,
        ]);

        // An admin created the account: no registration checks apply, unless the caller wants to test them
        // ($verified false: the account waits for the mail and the release like a self-registered one).
        $user->forceFill([
            'email_verified_at' => $verified ? now() : null,
            'approved_at' => $verified ? now() : null,
            'locale' => $locale?->value,
        ])->save();

        if (! $verified) {
            // In the language of the person's mail, not the one of the console that creates the account.
            $previous = app()->getLocale();
            app()->setLocale(($locale ?? LocaleCode::from((string) config('app.default_locale')))->value);

            try {
                $user->sendEmailVerificationNotification();
            } finally {
                app()->setLocale($previous);
            }
        }

        return $user;
    }

    /**
     * The broker "invitations". createToken() is not part of the PasswordBroker contract, only of the
     * concrete broker, so anything else is a configuration error.
     */
    private function broker(): PasswordBroker
    {
        $broker = Password::broker('invitations');

        if (! $broker instanceof PasswordBroker) {
            throw new LogicException('The password broker "invitations" must be '.PasswordBroker::class.', got '.$broker::class.'.');
        }

        return $broker;
    }
}
