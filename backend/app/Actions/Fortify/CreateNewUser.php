<?php

namespace App\Actions\Fortify;

use App\Core\LocaleCode;
use App\Models\User;
use App\Rules\NoAgentIdentifier;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

/**
 * Self-registration (Fortify /register). The account gets the role member
 * and waits for an admin to approve it; it stays locked until the mail
 * address is confirmed, a second factor is set up and the approval is given (EnsureEmailVerified, EnsureApproved).
 */
class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;

    /**
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $input = $this->validate($input);

        $user = new User([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);
        // The language of the request: mails that arise later (release, rejection) are written in it.
        $user->forceFill(['locale' => LocaleCode::tryFrom(app()->getLocale())?->value])->save();

        return $user;
    }

    /**
     * The rules of the registration. Whether the address is taken is not a rule: that would tell
     * the form which addresses have an account (RegisterController answers both cases alike, the
     * unique index of the database is the last safeguard).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function validate(array $input): array
    {
        return Validator::make($input, [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', new NoAgentIdentifier],
            'password' => $this->passwordRules(),
        ])->validate();
    }
}
