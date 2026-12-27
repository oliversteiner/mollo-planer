<?php

use App\Core\Rights\CoreRightsDefaults;

/*
 * Standard rights (docs/rollen-funktionen-rechte.md, §5). This file is the
 * seed for the tables roles, functions, function_rights and role_functions.
 * App\Support\RightsDefaults writes it; App\Support\Rights reads the tables.
 *
 * A right is a value of App\Core\Rights\CoreRight (base), App\Enums\Right
 * (planner) or App\Core\Addressbook\AddressbookRight (address book, included in billing.manage). A function is a named set of rights of one scope; the functions
 * made only of rights of the base come from there (CoreRightsDefaults). A role is a named set of functions of one scope.
 * 'project_cap' limits the project rights of a system role (null = all, [] =
 * none). projects.manageAny overrides the cap.
 */
return [
    'functions' => [
        'system' => [
            'create-projects' => [
                'names' => ['de' => 'Projekte anlegen', 'en' => 'Create projects'],
                'rights' => ['projects.create'],
            ],
            'all-projects' => [
                'names' => ['de' => 'Alle Projekte', 'en' => 'All projects'],
                'rights' => ['projects.viewAll', 'projects.manageAny'],
            ],
            'users-and-roles' => CoreRightsDefaults::SYSTEM_FUNCTIONS['users-and-roles'],
            'templates' => [
                'names' => ['de' => 'Vorlagen', 'en' => 'Templates'],
                'rights' => ['templates.manage'],
            ],
            'all-templates' => [
                'names' => ['de' => 'Alle Vorlagen', 'en' => 'All templates'],
                'rights' => ['templates.manageAny'],
            ],
            'ai-and-ideas' => [
                'names' => ['de' => 'KI und Ideen', 'en' => 'AI and ideas'],
                'rights' => ['assistant.use', 'ideas.create'],
            ],
            'all-ideas' => [
                'names' => ['de' => 'Alle Ideen', 'en' => 'All ideas'],
                'rights' => ['ideas.viewAny'],
            ],
            'operations' => CoreRightsDefaults::SYSTEM_FUNCTIONS['operations'],
            'status' => CoreRightsDefaults::SYSTEM_FUNCTIONS['status'],
            'billing' => [
                'names' => ['de' => 'Abrechnung', 'en' => 'Billing'],
                'rights' => ['billing.manage'],
            ],
            'agents' => CoreRightsDefaults::SYSTEM_FUNCTIONS['agents'],
        ],

        'project' => [
            'plan' => [
                'names' => ['de' => 'Planen', 'en' => 'Plan'],
                'rights' => ['milestone.create', 'milestone.update', 'todo.create', 'todo.update'],
            ],
            'contribute' => [
                'names' => ['de' => 'Mitarbeiten', 'en' => 'Contribute'],
                'rights' => ['task.create', 'task.updateOwn', 'task.assignSelf', 'task.move', 'comment.create', 'planer.export', 'document.create', 'document.update'],
            ],
            'manage-tasks' => [
                'names' => ['de' => 'Aufgaben verwalten', 'en' => 'Manage tasks'],
                'rights' => ['task.update', 'task.assign', 'task.delete', 'milestone.delete', 'todo.delete', 'comment.moderate', 'trash.restore'],
            ],
            'manage-project' => [
                'names' => ['de' => 'Projekt verwalten', 'en' => 'Manage project'],
                'rights' => ['project.update', 'project.archive', 'members.manage', 'aiContext.update', 'planer.import', 'document.manageAny'],
            ],
            'own-project' => [
                'names' => ['de' => 'Projekt besitzen', 'en' => 'Own project'],
                'rights' => ['project.delete', 'owner.manage', 'trash.purge'],
            ],
            'agent-work' => [
                'names' => ['de' => 'Plan und Aufgaben pflegen (Agent)', 'en' => 'Keep plan and tasks (agent)'],
                'rights' => ['planer.import', 'task.update', 'task.assign'],
            ],
        ],
    ],

    'roles' => [
        'system' => [
            'admin' => [
                'names' => ['de' => 'Admin', 'en' => 'Admin'],
                'functions' => ['create-projects', 'all-projects', 'users-and-roles', 'templates', 'all-templates', 'ai-and-ideas', 'all-ideas', 'operations', 'status', 'billing', 'agents'],
                'project_cap' => null,
            ],
            'projektleitung' => [
                'names' => ['de' => 'Projektleitung', 'en' => 'Project lead'],
                'functions' => ['create-projects', 'templates', 'ai-and-ideas', 'status'],
                'project_cap' => null,
            ],
            'koordination' => [
                'names' => ['de' => 'Koordination', 'en' => 'Coordination'],
                'functions' => ['create-projects', 'ai-and-ideas', 'status'],
                'project_cap' => null,
            ],
            'mitglied' => [
                'names' => ['de' => 'Mitglied', 'en' => 'Member'],
                'functions' => ['ai-and-ideas', 'status'],
                'project_cap' => null,
            ],
            'lesend' => [
                'names' => ['de' => 'Lesend', 'en' => 'Read only'],
                'functions' => ['status'],
                'project_cap' => [],
            ],
        ],

        'project' => [
            'owner' => [
                'names' => ['de' => 'Owner', 'en' => 'Owner'],
                'functions' => ['plan', 'contribute', 'manage-tasks', 'manage-project', 'own-project'],
            ],
            'manager' => [
                'names' => ['de' => 'Manager', 'en' => 'Manager'],
                'functions' => ['plan', 'contribute', 'manage-tasks', 'manage-project'],
            ],
            'member' => [
                'names' => ['de' => 'Mitglied', 'en' => 'Member'],
                'functions' => ['plan', 'contribute'],
            ],
            'guest' => [
                'names' => ['de' => 'Gast', 'en' => 'Guest'],
                'functions' => [],
            ],
            'agent' => [
                'names' => ['de' => 'Agent', 'en' => 'Agent'],
                'functions' => ['plan', 'contribute', 'agent-work'],
            ],
        ],
    ],
];
