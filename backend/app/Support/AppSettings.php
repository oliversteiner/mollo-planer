<?php

namespace App\Support;

use App\Enums\IconSet;
use App\Models\AppSetting;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Settings of the whole application that admins change at runtime.
 *
 * Two-factor authentication: on by default. Outside production an admin
 * may switch it off completely (no code at login, no setup, no lock of the
 * GraphQL API), to make local testing easier. In production it is always
 * on, whatever the database says, so a taken-over admin account cannot
 * switch the protection off.
 */
final class AppSettings
{
    private const TWO_FACTOR_ENABLED = 'two_factor_enabled';

    private const PROJECT_CREATOR_ROLE = 'project_creator_role';

    private const ICONS = 'icons';

    /**
     * Is a second factor required? Checked by the login and both locks.
     */
    public static function twoFactorEnabled(): bool
    {
        if (! self::twoFactorSwitchable()) {
            return true;
        }

        return (bool) (AppSetting::query()->where('key', self::TWO_FACTOR_ENABLED)->value('value') ?? true);
    }

    /**
     * May the setting be changed here? Never on a server (production and the test environment).
     */
    public static function twoFactorSwitchable(): bool
    {
        return ! DeploymentEnvironment::isLive();
    }

    public static function setTwoFactorEnabled(bool $enabled, User $admin): void
    {
        AppSetting::query()->updateOrCreate(['key' => self::TWO_FACTOR_ENABLED], ['value' => $enabled]);

        Log::warning('Two-factor authentication '.($enabled ? 'enabled' : 'disabled').' for the whole application.', [
            'admin_id' => $admin->getKey(),
            'environment' => app()->environment(),
        ]);
    }

    /**
     * The project role somebody gets in a project they create (standard:
     * owner). A stored key that is no role any more falls back to owner,
     * then to the default project role.
     */
    public static function projectCreatorRole(): Role
    {
        $key = AppSetting::query()->where('key', self::PROJECT_CREATOR_ROLE)->value('value');

        return Role::byKey(Role::SCOPE_PROJECT, (string) $key)
            ?? Role::byKey(Role::SCOPE_PROJECT, 'owner')
            ?? Role::defaultOf(Role::SCOPE_PROJECT)
            ?? throw new \RuntimeException('There is no project role.');
    }

    public static function setProjectCreatorRole(Role $role): void
    {
        AppSetting::query()->updateOrCreate(['key' => self::PROJECT_CREATOR_ROLE], ['value' => $role->key]);
    }

    /**
     * The icons of the installation (standard: free). A stored value that is no set any more counts as free, so the
     * login page always gets icons that exist.
     */
    public static function iconSet(): IconSet
    {
        $value = AppSetting::query()->where('key', self::ICONS)->value('value');

        return (is_string($value) ? IconSet::tryFrom($value) : null) ?? IconSet::FREE;
    }

    public static function setIconSet(IconSet $icons): void
    {
        AppSetting::query()->updateOrCreate(['key' => self::ICONS], ['value' => $icons->value]);
    }
}
