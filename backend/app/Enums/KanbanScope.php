<?php

namespace App\Enums;

/**
 * Which milestones the board shows, when it is not a single one. Values match
 * the GraphQL enum KanbanScope.
 */
enum KanbanScope: string
{
    /** Not released yet, or without a version (for example «Backlog»). */
    case UNRELEASED = 'unreleased';
    case ALL = 'all';
}
