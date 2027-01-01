<?php

namespace App\Console\Commands;

use App\Console\Concerns\ManagesUserAccounts;
use App\GraphQL\Errors\AccountRefusal;
use App\Services\UserDeactivation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;

/**
 * Deactivates a person the way an admin does in the app (deactivateUser), with --reactivate the way back: the same
 * service, so the same limits (the last active person who may manage users or roles stays) and the same log line. An
 * agent account goes another way and is refused.
 */
#[Signature('app:user-deactivate {user : E-mail address or id of the user}
    {--reactivate : Let a deactivated person in again}')]
#[Description('Deactivate a person (sessions and accesses end, data stays), or reactivate them')]
class UserDeactivate extends Command implements PromptsForMissingInput
{
    use ManagesUserAccounts;

    public function handle(UserDeactivation $deactivation): int
    {
        $user = $this->userOrFail();

        if ($user === null) {
            return self::FAILURE;
        }

        if ($user->isAgent()) {
            $this->components->error(__('console.user_deactivate.agent'));

            return self::FAILURE;
        }

        $reactivate = (bool) $this->option('reactivate');

        if ($reactivate !== $user->isDeactivated()) {
            $this->components->info($reactivate
                ? __('console.user_deactivate.active', ['name' => $user->name])
                : __('console.user_deactivate.already', ['name' => $user->name, 'date' => $user->deactivated_at->format('Y-m-d H:i')]));

            return self::SUCCESS;
        }

        $question = __($reactivate ? 'console.user_deactivate.confirm_reactivate' : 'console.user_deactivate.confirm', ['name' => $user->name, 'email' => $user->email]);

        if (! $this->requireTerminal() || ! $this->confirmWrite($question)) {
            return self::FAILURE;
        }

        if ($reactivate) {
            $deactivation->reactivate($user);
            $this->components->info(__('console.user_deactivate.reactivated', ['name' => $user->name]));

            return self::SUCCESS;
        }

        try {
            $ended = $deactivation->deactivate($user);
        } catch (AccountRefusal $refusal) {
            $this->components->error($refusal->getMessage());

            return self::FAILURE;
        }

        $this->components->info(__('console.user_deactivate.done', ['name' => $user->name]));
        $this->reportEndedAccess($ended);

        return self::SUCCESS;
    }
}
