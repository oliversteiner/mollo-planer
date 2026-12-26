<?php

namespace App\Core\Rights;

/**
 * The standard functions made only of rights of the base (CoreRight). config/permissions.php of the app places them
 * among its own and gives them to its roles; the tables are written from there (App\Support\RightsDefaults).
 */
final class CoreRightsDefaults
{
    /** @var array<string, array{names: array{de: string, en: string}, rights: list<string>}> */
    public const array SYSTEM_FUNCTIONS = [
        'users-and-roles' => [
            'names' => ['de' => 'Benutzer und Rollen', 'en' => 'Users and roles'],
            'rights' => ['users.manage', 'roles.manage'],
        ],
        'operations' => [
            'names' => ['de' => 'Betrieb', 'en' => 'Operations'],
            'rights' => ['settings.manage', 'database.view'],
        ],
        'status' => [
            'names' => ['de' => 'Status', 'en' => 'Status'],
            'rights' => ['system.view'],
        ],
        'agents' => [
            'names' => ['de' => 'Agenten', 'en' => 'Agents'],
            'rights' => ['agents.manage'],
        ],
    ];
}
