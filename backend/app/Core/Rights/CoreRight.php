<?php

namespace App\Core\Rights;

/**
 * The rights of the base: accounts, roles, members of an area, agents, settings (Auftrag 125, K2b). The app adds its
 * own with the RightsCatalog. The values are stored in the tables and match the GraphQL enum Right. The short texts
 * are in lang/{de,en}/core_rights.php, the standard functions made of these rights in CoreRightsDefaults.
 */
enum CoreRight: string implements RegisteredRight
{
    // Area
    case MEMBERS_MANAGE = 'members.manage';
    /** Grant or take away a role that carries owner.manage or the right to delete the area. */
    case OWNER_MANAGE = 'owner.manage';

    // System
    /** Full user list, create, change and delete users. */
    case USERS_MANAGE = 'users.manage';
    /** Roles and functions in the settings. */
    case ROLES_MANAGE = 'roles.manage';
    /** App settings, for example the two-factor switch. */
    case SETTINGS_MANAGE = 'settings.manage';
    /** The status page. */
    case SYSTEM_VIEW = 'system.view';
    /** The database documentation. */
    case DATABASE_VIEW = 'database.view';
    /**
     * Agents (Auftrag 76): create them, their persona, projects, accesses, deactivate them; templates and shared rules; the
     * launch configuration for the CLI. Does not need users.manage. Never for an agent account: agents do not manage agents.
     */
    case AGENTS_MANAGE = 'agents.manage';

    public function scope(): string
    {
        return match ($this) {
            self::MEMBERS_MANAGE, self::OWNER_MANAGE => self::SCOPE_PROJECT,
            default => self::SCOPE_SYSTEM,
        };
    }

    public function isSystem(): bool
    {
        return $this->scope() === self::SCOPE_SYSTEM;
    }

    public function holdsWhenArchived(): bool
    {
        return false;
    }

    public function isNeverForAgents(): bool
    {
        return $this === self::AGENTS_MANAGE;
    }

    public function label(?string $locale = null): string
    {
        return (string) __('core_rights.'.$this->value, [], $locale);
    }
}
