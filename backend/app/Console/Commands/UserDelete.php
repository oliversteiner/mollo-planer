<?php

namespace App\Console\Commands;

use App\Console\Concerns\ManagesUserAccounts;
use App\Services\UserDeletion;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\PromptsForMissingInput;

use function Laravel\Prompts\text;

/**
 * Deletes an account, for example a test account after a check. The rules are the ones of deleteUser (UserDeletion):
 * the last person with users.manage or roles.manage stays, no project loses its last member who may delete it, an agent
 * account is not deleted here. Before it is deleted the account and what goes with it are shown and the address is
 * asked as the confirmation; --force replaces that question (for scripts). Nothing is changed when a rule refuses.
 */
#[Signature('app:user-delete {user : E-mail address or id of the user}
    {--force : Delete without asking for the address (for scripts)}')]
#[Description('Delete a user account (shows what goes with it, asks for the address)')]
class UserDelete extends Command implements PromptsForMissingInput
{
    use ManagesUserAccounts;

    public function handle(UserDeletion $deletion): int
    {
        $user = $this->userOrFail();

        if ($user === null) {
            return self::FAILURE;
        }

        $refusal = $deletion->refusal($user);

        if ($refusal !== null) {
            $this->components->error($refusal);

            return self::FAILURE;
        }

        $content = $deletion->contentOf($user);
        $this->components->twoColumnDetail(__('console.user_delete.account'), $user->name.' <'.$user->email.'>');
        $this->components->twoColumnDetail(__('console.user_delete.role'), $user->role->key ?? '-');

        if ($content !== []) {
            $this->components->twoColumnDetail(__('console.user_delete.content'), __('console.user_delete.content_counts', $content));
        }

        if (! $this->option('force') && ! $this->confirmedByAddress((string) $user->email)) {
            return self::FAILURE;
        }

        $refusal = $deletion->delete($user);

        if ($refusal !== null) {
            $this->components->error($refusal);

            return self::FAILURE;
        }

        $this->logIntervention($user, 'delete');
        $this->components->info(__('console.user_delete.done', ['name' => $user->name]));

        return self::SUCCESS;
    }

    /** The address typed as the confirmation; without a terminal there is nobody to ask. */
    private function confirmedByAddress(string $email): bool
    {
        if (! $this->input->isInteractive()) {
            $this->components->error(__('console.user_delete.needs_force'));

            return false;
        }

        $typed = text(label: __('console.user_delete.confirm', ['email' => $email]));

        if (mb_strtolower(trim($typed)) !== mb_strtolower($email)) {
            $this->components->warn(__('console.user.aborted'));

            return false;
        }

        return true;
    }
}
