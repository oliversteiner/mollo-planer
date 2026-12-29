<?php

namespace App\Support;

use App\Core\Activity\ActivityTypes;
use App\Models\Comment;
use App\Models\Document;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\Todo;

/**
 * What the planner records in the activity log of the base (docs/protokoll.md §5). Private ideas are not in it, and
 * neither are prices and customers, which only some members of a project may see.
 */
final class PlannerActivity
{
    public static function types(): ActivityTypes
    {
        return (new ActivityTypes)->models(Project::class, Milestone::class, Todo::class, Task::class, Comment::class, Document::class, Label::class);
    }
}
