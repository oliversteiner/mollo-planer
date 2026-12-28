<?php

namespace App\Console\Commands;

use App\Console\Concerns\AsksBeforeWriting;
use App\Core\LocaleCode;
use App\Core\Locales;
use App\Models\Role;
use App\Rules\NoAgentIdentifier;
use App\Services\UserInvitation;
use App\Support\PasswordPolicy;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates a user with a system role (member by default), for example a test account. Like app:create-admin: by default
 * an invitation mail lets the person set their password; with --password it is entered here, hidden, and never comes
 * from the command line. --verified (only with --password) marks the address as confirmed and releases the account at
 * once, for addresses that receive no mail; without it the account waits for the mail and the release like a
 * self-registered one. An agent account is made with app:create-agent only.
 */
#[Signature('app:create-user
    {name : Full name}
    {email : Email address, used to log in}
    {--role=mitglied : Key of a system role (admin, koordination, mitglied, lesend)}
    {--password : Enter the password now (hidden) instead of sending an invitation mail}
    {--verified : With --password: the address counts as confirmed and the account is released at once}
    {--locale= : Language of the invitation mail (a code of config/locales.json), default APP_LOCALE (not the language of the output)}')]
#[Description('Create a user (member by default), by invitation mail or with a password entered here')]
class CreateUser extends Command implements PromptsForMissingInput
{
    use AsksBeforeWriting;

    public function handle(UserInvitation $invitation): int
    {
        $locale = LocaleCode::tryFrom((string) ($this->option('locale') ?: config('app.default_locale')));

        if ($locale === null) {
            $this->components->error(__('console.create_user.invalid_locale', ['codes' => implode(', ', app(Locales::class)->availableCodes())]));

            return self::FAILURE;
        }

        $role = $this->role();

        if ($role === null) {
            return self::FAILURE;
        }

        if ($this->option('verified') && ! $this->option('password')) {
            $this->components->error(__('console.create_user.verified_needs_password'));

            return self::FAILURE;
        }

        $input = ['name' => trim((string) $this->argument('name')), 'email' => trim((string) $this->argument('email'))];
        $validator = Validator::make($input, $this->rules());

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        if ($role->key === 'admin') {
            $this->components->warn(__('console.create_user.admin_warning', ['email' => $input['email']]));
        }

        if (! $this->option('password')) {
            $user = $invitation->invite($input['name'], $input['email'], $role, $locale);
            $this->components->info(__('console.create_user.invited', ['email' => $input['email'], 'role' => $role->key]));
        } elseif (! $this->input->isInteractive()) {
            $this->components->error(__('console.create_user.password_needs_interaction'));

            return self::FAILURE;
        } else {
            $user = $invitation->create($input['name'], $input['email'], $role, $this->askForPassword(), null, $locale, (bool) $this->option('verified'));
            $this->components->info(__($this->option('verified') ? 'console.create_user.created_verified' : 'console.create_user.created', ['email' => $input['email'], 'role' => $role->key]));
        }

        $this->logIntervention($user, 'create-user', ['role' => $role->key]);

        return self::SUCCESS;
    }

    /** The role of the option; an error message and null for an unknown one or the one of an agent. */
    private function role(): ?Role
    {
        $key = mb_strtolower(trim((string) $this->option('role')));
        $roles = collect(Role::ofScope(Role::SCOPE_SYSTEM))->keyBy('key');

        if ($key === 'agent') {
            $this->components->error(__('console.create_user.agent'));

            return null;
        }

        $role = $roles->get($key);

        if ($role === null) {
            $this->components->error(__('console.create_user.unknown_role', ['role' => $key, 'roles' => $roles->keys()->implode(', ')]));
        }

        return $role;
    }

    /**
     * Same rules as CreateUserInput in the GraphQL schema.
     *
     * @return array<string, list<string|ValidationRule>>
     */
    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'email', 'unique:users,email', new NoAgentIdentifier],
        ];
    }

    private function askForPassword(): string
    {
        $password = password(
            label: __('console.create_user.password'),
            required: true,
            validate: ['password' => PasswordPolicy::rules()],
        );

        password(
            label: __('console.create_user.password_confirmation'),
            required: true,
            validate: fn (string $value): ?string => $value === $password ? null : __('console.create_user.password_mismatch'),
        );

        return $password;
    }

    /**
     * @return array<string, \Closure(): string>
     */
    protected function promptForMissingArgumentsUsing(): array
    {
        return [
            'name' => fn (): string => text(label: __('console.create_user.name'), required: true),
            'email' => fn (): string => text(label: __('console.create_user.email'), required: true),
        ];
    }
}
