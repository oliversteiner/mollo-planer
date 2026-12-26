<?php

namespace App\Enums;

use App\Core\Rights\RegisteredRight;

/**
 * The rights of the planner (docs/rollen-funktionen-rechte.md, §4); those of
 * the base (accounts, roles, members, agents, settings) are in
 * App\Core\Rights\CoreRight. App\Support\PlannerRights registers these with
 * the base. The values of both match the GraphQL enum Right. A right belongs
 * to exactly one scope: project rights hold within one project, system rights
 * in the whole app.
 *
 * Which role has which right is data (tables roles, functions,
 * function_rights, role_functions) and is answered only by
 * App\Support\Rights. The short texts for the settings page are in
 * lang/{de,en}/rights.php.
 */
enum Right: string implements RegisteredRight
{
    // Project
    case PROJECT_UPDATE = 'project.update';
    case PROJECT_DELETE = 'project.delete';
    /** Archive a project and bring it back. */
    case PROJECT_ARCHIVE = 'project.archive';
    case MILESTONE_CREATE = 'milestone.create';
    case MILESTONE_UPDATE = 'milestone.update';
    case MILESTONE_DELETE = 'milestone.delete';
    case TODO_CREATE = 'todo.create';
    case TODO_UPDATE = 'todo.update';
    case TODO_DELETE = 'todo.delete';
    case TASK_CREATE = 'task.create';
    case TASK_UPDATE = 'task.update';
    /** Change tasks created by the person (not those of others). */
    case TASK_UPDATE_OWN = 'task.updateOwn';
    case TASK_ASSIGN = 'task.assign';
    /** Assign a task to oneself (or remove oneself as assignee). */
    case TASK_ASSIGN_SELF = 'task.assignSelf';
    case TASK_MOVE = 'task.move';
    case TASK_DELETE = 'task.delete';
    case COMMENT_CREATE = 'comment.create';
    /** Delete comments written by someone else. Editing them is never allowed. */
    case COMMENT_MODERATE = 'comment.moderate';
    case TRASH_RESTORE = 'trash.restore';
    case TRASH_PURGE = 'trash.purge';
    case PLANER_EXPORT = 'planer.export';
    case PLANER_IMPORT = 'planer.import';
    case AI_CONTEXT_UPDATE = 'aiContext.update';
    /** Create documents in the project. */
    case DOCUMENT_CREATE = 'document.create';
    /** Change documents that belong to the person or are shared for editing (the share level alone is not enough). */
    case DOCUMENT_UPDATE = 'document.update';
    /** See every document of the project (private ones too), change, share, hand over and delete them. */
    case DOCUMENT_MANAGE_ANY = 'document.manageAny';

    // System
    case PROJECTS_CREATE = 'projects.create';
    /** See every project, even without membership. */
    case PROJECTS_VIEW_ALL = 'projects.viewAll';
    /** Every project right in every project, whatever the membership. */
    case PROJECTS_MANAGE_ANY = 'projects.manageAny';
    /** Create and duplicate templates, change and delete one's own. */
    case TEMPLATES_MANAGE = 'templates.manage';
    /** Change and delete the templates of others. */
    case TEMPLATES_MANAGE_ANY = 'templates.manageAny';
    case ASSISTANT_USE = 'assistant.use';
    case IDEAS_CREATE = 'ideas.create';
    case IDEAS_VIEW_ANY = 'ideas.viewAny';
    /**
     * Billing (Auftrag 39): customers, prices of milestones, invoices, the sender and letterhead. Independent of the roles in
     * a project: an owner without it sees neither prices nor customers. Never for an agent account (Rights).
     */
    case BILLING_MANAGE = 'billing.manage';

    /** Rights that hold in the whole app. Every other right is a project right. */
    private const SYSTEM = [
        self::PROJECTS_CREATE,
        self::PROJECTS_VIEW_ALL,
        self::PROJECTS_MANAGE_ANY,
        self::TEMPLATES_MANAGE,
        self::TEMPLATES_MANAGE_ANY,
        self::ASSISTANT_USE,
        self::IDEAS_CREATE,
        self::IDEAS_VIEW_ANY,
        self::BILLING_MANAGE,
    ];

    public function scope(): string
    {
        return in_array($this, self::SYSTEM, true) ? self::SCOPE_SYSTEM : self::SCOPE_PROJECT;
    }

    /**
     * Still holds in an archived project (rollen-funktionen-rechte.md §7.7):
     * reading (the export is reading), bringing it back, restoring from its
     * trash. Every other project right ends with the archive.
     */
    public function holdsWhenArchived(): bool
    {
        return in_array($this, [self::PROJECT_ARCHIVE, self::TRASH_RESTORE, self::PLANER_EXPORT], true);
    }

    public function isSystem(): bool
    {
        return $this->scope() === self::SCOPE_SYSTEM;
    }

    /** Prices, customers and invoices never reach an agent or the connector (Auftrag 39). */
    public function isNeverForAgents(): bool
    {
        return $this === self::BILLING_MANAGE;
    }

    /** Short text for the settings page. */
    public function label(?string $locale = null): string
    {
        return (string) __('rights.'.$this->value, [], $locale);
    }
}
