<?php

namespace App\Support;

use App\Core\Rights\RightsScope;
use App\Enums\Right;
use App\Models\User;

/** Who may assign a task to whom. A rule of the planner; the rights themselves are answered by App\Support\Rights. */
final class TaskAssignment
{
    /**
     * May the actor assign the task to $assigneeId? With task.assign any
     * assignment is allowed. With only task.assignSelf the actor may assign
     * the task to themselves, or remove the assignment if it is theirs.
     * Leaving the assignment as it is needs no right (a new task without
     * assignee, docs/fix-m1-abnahme.md F3.1); creating or changing the task
     * is checked by its policy.
     */
    public static function allows(User $actor, RightsScope $scope, int|string|null $assigneeId, int|string|null $currentAssigneeId): bool
    {
        if ((string) $assigneeId === (string) $currentAssigneeId) {
            return true;
        }

        if (Rights::allows($actor, Right::TASK_ASSIGN, $scope)) {
            return true;
        }

        if (! Rights::allows($actor, Right::TASK_ASSIGN_SELF, $scope)) {
            return false;
        }

        $self = (string) $actor->getKey();

        return (string) $assigneeId === $self
            || ($assigneeId === null && (string) $currentAssigneeId === $self);
    }
}
