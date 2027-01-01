<?php

namespace App\Console\Commands;

use App\Core\Rights\CoreRight;
use App\Core\Rights\DefaultsAddMissing;
use App\Policies\UserPolicy;
use App\Services\AccountChange;
use App\Support\Rights;
use App\Support\RightsDefaults;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

#[Signature('permissions:sync-defaults {--check : Only list what is missing in the tables (standard roles and functions, and what --add-missing would add), change nothing (exit code 2 when there is anything)} {--add-missing : Add only what is new in config/permissions.php, overwrite nothing (safe for every deployment)}')]
#[Description('Write the standard roles and rights from config/permissions.php into the tables (without options: reset them; --add-missing: only add what is new)')]
class PermissionsSyncDefaults extends Command
{
    /**
     * Exit code of --check when something is missing. Every other failure (an exception, no database) ends with the usual
     * code 1, so a caller (deploy/deploy.sh) can tell "something is missing" from "the check could not run".
     */
    public const EXIT_MISSING = 2;

    /**
     * Without an option: restores the standard rows (RESETS what was changed in the settings; roles and functions that are not
     * in the config stay). --add-missing only adds what is new and overwrites nothing. --check writes nothing.
     */
    public function handle(): int
    {
        if ($this->option('check')) {
            return $this->check();
        }

        if ($this->option('add-missing')) {
            return $this->addMissing();
        }

        try {
            AccountChange::run(fn () => $this->reset());
        } catch (ValidationException $refused) {
            Rights::clearCache();
            $this->components->error($refused->getMessage());

            return self::FAILURE;
        }

        $this->info('Standard rights written.');

        return self::SUCCESS;
    }

    /**
     * Somebody active keeps users.manage and roles.manage, as when the settings change them (Auftrag 173 D). A new
     * installation has nobody yet.
     *
     * @throws ValidationException
     */
    private function reset(): void
    {
        $held = array_filter(UserPolicy::PROTECTED_RIGHTS, fn (CoreRight $right): bool => Rights::countUsersWith($right) > 0);

        RightsDefaults::apply();

        foreach ($held as $right) {
            if (Rights::countUsersWith($right) === 0) {
                throw ValidationException::withMessages(['rights' => __('roles.last_holder', ['right' => $right->label()])]);
            }
        }
    }

    private function addMissing(): int
    {
        ['added' => $added, 'skipped' => $skipped] = DefaultsAddMissing::apply();

        if ($added === []) {
            $this->components->info(__('console.permissions_add.nothing'));
        } else {
            foreach ($added as $entry) {
                $this->line("  + $entry");
            }

            $this->components->info(__('console.permissions_add.added', ['count' => count($added)]));
        }

        $this->reportSkipped($skipped);

        $extra = DefaultsAddMissing::notInTheFile();

        if ($extra !== []) {
            $this->line(__('console.permissions_add.extra', ['entries' => implode(', ', $extra)]));
        }

        return self::SUCCESS;
    }

    /** @param  list<string>  $skipped */
    private function reportSkipped(array $skipped): void
    {
        if ($skipped === []) {
            return;
        }

        $this->line(__('console.permissions_add.skipped', ['count' => count($skipped)]));

        foreach ($skipped as $entry) {
            $this->line("  - $entry");
        }
    }

    private function check(): int
    {
        $plan = DefaultsAddMissing::plan();
        $missing = array_values(array_unique([...RightsDefaults::missing(), ...$plan['added']]));

        if ($missing === []) {
            $this->components->info(__('console.permissions_check.complete'));
            $this->reportSkipped($plan['skipped']);

            return self::SUCCESS;
        }

        foreach ($missing as $entry) {
            $this->line("  $entry");
        }

        $this->components->error(__('console.permissions_check.missing', ['count' => count($missing)]));
        $this->reportSkipped($plan['skipped']);

        return self::EXIT_MISSING;
    }
}
