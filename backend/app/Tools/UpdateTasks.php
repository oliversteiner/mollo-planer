<?php

namespace App\Tools;

use App\Models\User;
use App\Services\PlanTaskUpdates;
use App\Services\PlanTaskUpdatesRefused;
use App\Tools\Support\ToolArguments;

class UpdateTasks extends Tool
{
    public function name(): string
    {
        return 'update_tasks';
    }

    public function description(): string
    {
        return 'Sets status, commits, assigneeEmail, title, labels of tasks, atomically, no export needed. Omitted fields stay, null clears. Optional base_revision: abort if the plan changed since.';
    }

    public function schema(): array
    {
        return Schema::input([
            'project_id' => Schema::string('Project ID.'),
            'base_revision' => Schema::integer('Optional: abort if the plan is newer.'),
            'tasks' => Schema::list(Schema::object([
                'id' => Schema::string('k-<id> or number.'),
                'status' => Schema::string(null, ['idea', 'planned', 'open', 'in_progress', 'review', 'done']),
                'add_commit' => Schema::string('Append a hash (task done).'),
                'commits' => Schema::list(Schema::string(), 'Replace the list; ["none"]: done without one.'),
                'commit' => Schema::string('Deprecated, use add_commit.'),
                'assigneeEmail' => Schema::string('Member email or null.'),
                'title' => Schema::string('2-160 characters.'),
                'labels' => Schema::list(Schema::string(), 'All label keys of the task (existing labels only).'),
            ], null, ['id']), 'Tasks to update (max 500).'),
            'dry_run' => Schema::boolean('Preview only.'),
        ], ['project_id', 'tasks']);
    }

    /**
     * The work is in PlanTaskUpdates (the assistant uses it too); this only checks the arguments and names the person.
     */
    public function handle(User $actor, array $arguments): ToolResult
    {
        $validated = $this->validate(
            $arguments,
            [
                'project_id' => ['required'],
                'base_revision' => ['sometimes', 'nullable', 'integer'],
                'tasks' => ['required', 'array', 'min:1', 'max:500'],
                'tasks.*.id' => ['required'],
                'tasks.*.status' => ['sometimes', 'in:idea,planned,open,in_progress,review,done'],
                'tasks.*.commit' => ['sometimes', 'nullable', 'string'],
                'tasks.*.add_commit' => ['sometimes', 'string'],
                'tasks.*.commits' => ['sometimes', 'array'],
                'tasks.*.commits.*' => ['string'],
                'tasks.*.assigneeEmail' => ['sometimes', 'nullable', 'string'],
                'tasks.*.title' => ['sometimes', 'string'],
                'tasks.*.labels' => ['sometimes', 'array'],
                'tasks.*.labels.*' => ['string'],
                'dry_run' => ['sometimes', 'boolean'],
            ],
            [
                'project_id.required' => 'Give project_id (from list_projects).',
                'tasks.required' => 'Give tasks: [{ id, status?, add_commit?, commits?, assigneeEmail?, title?, labels? }].',
                'tasks.*.status.in' => 'status must be idea, planned, open, in_progress, review or done.',
            ],
        );

        foreach ($validated['tasks'] as $index => $task) {
            ToolArguments::id($task['id'], 'k', "tasks[{$index}].id");
        }

        try {
            return ToolResult::json(app(PlanTaskUpdates::class)->apply(
                $actor,
                (string) $validated['project_id'],
                $validated['tasks'],
                isset($validated['base_revision']) ? (int) $validated['base_revision'] : null,
                (bool) ($validated['dry_run'] ?? false),
            ));
        } catch (PlanTaskUpdatesRefused $refused) {
            return ToolResult::error($refused->getMessage());
        }
    }
}
