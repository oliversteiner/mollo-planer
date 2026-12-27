<?php

namespace App\GraphQL\Queries;

use App\Enums\TaskStatus;
use App\GraphQL\Concerns\ResolvesViewer;
use App\Models\Project;
use App\Services\KanbanBoard as Board;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Query.kanbanBoard and Query.kanbanCards: the board with its numbers and the cards at first, then more cards of one
 * column or todo. A project the viewer may not see gives null, like one that does not exist.
 */
class KanbanBoard
{
    use ResolvesViewer;

    public function __construct(private readonly Board $board) {}

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>|null
     */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): ?array
    {
        $project = $this->project($args, $context);

        return $project === null ? null : $this->board->board($project, $this->viewer($context), $args['filter'] ?? [], $args['grouped'], $args['columns'] ?? []);
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<string, mixed>|null
     */
    public function cards(mixed $root, array $args, GraphQLContext $context): ?array
    {
        $project = $this->project($args, $context);

        return $project === null ? null : $this->board->cards(
            $project,
            $this->viewer($context),
            $args['filter'] ?? [],
            TaskStatus::from($args['status']),
            $args['todoId'] ?? null,
            $args['offset'],
            $args['first'] ?? null,
        );
    }

    /** @param  array<string, mixed>  $args */
    private function project(array $args, GraphQLContext $context): ?Project
    {
        return Project::query()->visibleTo($this->viewer($context))->find($args['projectId']);
    }
}
