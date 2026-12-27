<?php

namespace App\Services;

use App\Enums\KanbanPerson;
use App\Enums\KanbanScope;
use App\Enums\ReleaseStatus;
use App\Enums\TaskStatus;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The board of a large project (docs/ux-kanban.md, Auftrag 144 B): the numbers of every column for the chosen
 * milestones and filter, and only the cards the page shows. Reading only; who may see the project is decided before
 * (Queries\KanbanBoard, Queries\KanbanCards).
 *
 * The number of queries does not depend on the number of tasks, todos or opened todos.
 *
 * @phpstan-type Filter array{scope?: string|null, milestoneId?: int|string|null, person?: string|null, assigneeId?: int|string|null, labelId?: int|string|null}
 * @phpstan-type ColumnWish array{status: string, closed?: bool|null, first?: int|null, todoRows?: int|null, todos?: list<array{id: int|string, first?: int|null}>|null}
 * @phpstan-type Row array{todo: Todo, total: int, tasks: Models<int, Task>|null}
 * @phpstan-type Column array{status: TaskStatus, total: int, scopeTotal: int, tasks: Models<int, Task>|null, todoTotal: int, todos: list<Row>}
 */
class KanbanBoard
{
    /** Cards at first in a column without groups, and in one todo of a column. */
    public const CARDS = 30;

    /** Cards at first in «Done», by the time of finishing. */
    public const DONE_CARDS = 20;

    /** Todo rows at first in a grouped column. */
    public const TODO_ROWS = 50;

    /**
     * @param  Filter  $filter
     * @param  list<ColumnWish>  $wishes  what the page shows of a column; a column that is not named has the defaults
     * @return array{milestoneCount: int, total: int, scopeTotal: int, grouped: bool, formerMembers: Models<int, User>, columns: list<Column>}
     */
    public function board(Project $project, User $viewer, array $filter, bool $grouped, array $wishes = []): array
    {
        $milestones = $this->milestonesInScope($project, $filter);
        $todos = $this->todosInOrder($milestones);
        // One todo needs no rows (UX rule 3).
        $grouped = $grouped && $todos->count() > 1;

        $counts = $this->countByStatusAndTodo($this->filtered($project, $viewer, $filter, $milestones));
        $scopeCounts = $this->isFiltering($filter)
            ? $this->countByStatusAndTodo($this->inScope($project, $milestones))
            : $counts;

        $wishes = collect($wishes)->keyBy('status');
        $plans = array_map(
            fn (TaskStatus $status): array => $this->plan($status, $grouped, $wishes->get($status->value) ?? ['status' => $status->value], $counts->get($status->value) ?? collect(), $todos),
            TaskStatus::cases(),
        );

        $cards = $this->cardsOf($plans, fn (): Builder => $this->filtered($project, $viewer, $filter, $milestones));
        $rows = Todo::query()->whereKey(collect($plans)->pluck('rows')->flatten()->unique()->all())->get()->keyBy('id');

        return [
            'milestoneCount' => $milestones->count(),
            'total' => (int) $counts->flatten()->sum(),
            'scopeTotal' => (int) $scopeCounts->flatten()->sum(),
            'grouped' => $grouped,
            'formerMembers' => $this->formerMembers($project),
            'columns' => array_map(function (array $plan) use ($counts, $scopeCounts, $cards, $rows): array {
                $status = $plan['status']->value;
                $inTodo = $counts->get($status) ?? collect();

                return [
                    'status' => $plan['status'],
                    'total' => (int) $inTodo->sum(),
                    'scopeTotal' => (int) ($scopeCounts->get($status) ?? collect())->sum(),
                    'tasks' => $plan['flat'] === null ? null : $cards[$status]['flat'],
                    'todoTotal' => $plan['todoTotal'],
                    'todos' => array_map(fn (int $id): array => [
                        'todo' => $rows[$id],
                        'total' => (int) $inTodo[$id],
                        'tasks' => isset($plan['open'][$id]) ? $cards[$status][$id] : null,
                    ], $plan['rows']),
                ];
            }, $plans),
        ];
    }

    /**
     * More cards of one column, or of one todo in it: «Show more» and opening a todo.
     *
     * @param  Filter  $filter
     * @return array{total: int, remaining: int, tasks: Models<int, Task>}
     */
    public function cards(Project $project, User $viewer, array $filter, TaskStatus $status, int|string|null $todoId, int $offset, ?int $first): array
    {
        $tasks = $this->filtered($project, $viewer, $filter, $this->milestonesInScope($project, $filter))
            ->when($todoId !== null, fn (Builder $query) => $query->where('tasks.todo_id', $todoId));

        $total = (clone $tasks)->where('tasks.status', $status->value)->count();
        $page = $this->inBoardOrder($tasks, $status)->offset($offset)->limit($first ?? $this->firstPage($status))->get();

        return ['total' => $total, 'remaining' => max(0, $total - $offset - $page->count()), 'tasks' => $page];
    }

    /**
     * What a column shows: its todo rows in order and how many cards of which list.
     *
     * @param  ColumnWish  $wish
     * @param  Collection<int, int>  $counts  todo id => tasks in this column
     * @param  Collection<int, int>  $todos  all todos in scope, in the order of the project
     * @return array{status: TaskStatus, flat: int|null, todoTotal: int, rows: list<int>, open: array<int, int>}
     */
    private function plan(TaskStatus $status, bool $grouped, array $wish, Collection $counts, Collection $todos): array
    {
        $plan = ['status' => $status, 'flat' => null, 'todoTotal' => 0, 'rows' => [], 'open' => []];

        if ($wish['closed'] ?? false) {
            return $plan;
        }

        // «Done» is never grouped: groups would tear the order by time apart.
        if (! $grouped || $status === TaskStatus::DONE) {
            return [...$plan, 'flat' => $wish['first'] ?? $this->firstPage($status)];
        }

        $all = $todos->filter(fn (int $id): bool => $counts->has($id))->values();
        $rows = array_values($all->take($wish['todoRows'] ?? self::TODO_ROWS)->all());
        $asked = collect($wish['todos'] ?? [])->mapWithKeys(fn (array $todo): array => [(int) $todo['id'] => $todo['first'] ?? self::CARDS]);
        $open = [];

        foreach ($rows as $index => $id) {
            if ($index === 0 || $asked->has($id)) {
                $open[$id] = $asked->get($id, self::CARDS);
            }
        }

        return [...$plan, 'todoTotal' => $all->count(), 'rows' => $rows, 'open' => $open];
    }

    /**
     * The cards of all lists of the board: one query for the numbers of the cards in groups, one per column without
     * groups, and one for the tasks themselves.
     *
     * @param  list<array{status: TaskStatus, flat: int|null, todoTotal: int, rows: list<int>, open: array<int, int>}>  $plans
     * @param  callable(): Builder<Task>  $tasks
     * @return array<string, array<int|string, Models<int, Task>>> status => ('flat' or todo id) => cards
     */
    private function cardsOf(array $plans, callable $tasks): array
    {
        $ids = [];
        $grouped = [];

        foreach ($plans as $plan) {
            $status = $plan['status'];

            if ($plan['flat'] !== null) {
                $ids[$status->value]['flat'] = $this->inBoardOrder($tasks(), $status)->limit($plan['flat'])->pluck('tasks.id')->all();
            }

            foreach ($plan['open'] as $todoId => $first) {
                $ids[$status->value][$todoId] = [];
                $grouped[$status->value][$first][] = $todoId;
            }
        }

        if ($grouped !== []) {
            $ranked = $tasks()->toBase()->select(['tasks.id', 'tasks.status', 'tasks.todo_id'])
                ->selectRaw('row_number() over (partition by tasks.status, tasks.todo_id order by tasks.board_position, tasks.id) as place');
            $wanted = DB::query()->fromSub($ranked, 'ranked')->orderBy('place')->where(function (QueryBuilder $query) use ($grouped): void {
                foreach ($grouped as $status => $byFirst) {
                    foreach ($byFirst as $first => $todoIds) {
                        $query->orWhere(fn (QueryBuilder $list) => $list->where('status', $status)->whereIn('todo_id', $todoIds)->where('place', '<=', $first));
                    }
                }
            });

            foreach ($wanted->get() as $row) {
                $ids[$row->status][(int) $row->todo_id][] = (int) $row->id;
            }
        }

        $models = Task::query()->whereKey(collect($ids)->flatten()->all())->get()->keyBy('id');

        return array_map(
            fn (array $lists): array => array_map(fn (array $list): Models => new Models(array_values(array_filter(array_map(fn (int|string $id): ?Task => $models->get($id), $list)))), $lists),
            $ids,
        );
    }

    /**
     * «Done» by the time of finishing, newest first (tasks from before the time was kept have none and come last);
     * every other column by its place on the board.
     *
     * @param  Builder<Task>  $tasks
     * @return Builder<Task>
     */
    private function inBoardOrder(Builder $tasks, TaskStatus $status): Builder
    {
        $tasks->where('tasks.status', $status->value);

        return $status === TaskStatus::DONE
            ? $tasks->orderByDesc('tasks.done_at')->orderByDesc('tasks.id')
            : $tasks->orderBy('tasks.board_position')->orderBy('tasks.id');
    }

    private function firstPage(TaskStatus $status): int
    {
        return $status === TaskStatus::DONE ? self::DONE_CARDS : self::CARDS;
    }

    /**
     * The milestones the board is about, in the order of the project. One of another project gives none, like an
     * unknown one.
     *
     * @param  Filter  $filter
     * @return Collection<int, int>
     */
    private function milestonesInScope(Project $project, array $filter): Collection
    {
        $milestone = $filter['milestoneId'] ?? null;
        $scope = KanbanScope::from($filter['scope'] ?? KanbanScope::UNRELEASED->value);

        return Milestone::query()
            ->where('project_id', $project->getKey())
            ->when($milestone !== null, fn (Builder $query) => $query->whereKey($milestone))
            ->when($milestone === null && $scope === KanbanScope::UNRELEASED, fn (Builder $query) => $query->where(
                fn (Builder $open) => $open->whereNull('release_version')->orWhereNull('release_status')->orWhere('release_status', '!=', ReleaseStatus::RELEASED->value),
            ))
            ->orderBy('position')
            ->orderBy('id')
            ->toBase()
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id);
    }

    /**
     * The todos of these milestones, by milestone and then by their place in it.
     *
     * @param  Collection<int, int>  $milestones
     * @return Collection<int, int>
     */
    private function todosInOrder(Collection $milestones): Collection
    {
        $byMilestone = Todo::query()->whereIn('milestone_id', $milestones->all())->orderBy('position')->orderBy('id')->toBase()->get(['id', 'milestone_id'])->groupBy('milestone_id');

        return $milestones->flatMap(fn (int $id): Collection => ($byMilestone->get($id) ?? collect())->map(fn (object $todo): int => (int) $todo->id))->values();
    }

    /**
     * @param  Collection<int, int>  $milestones
     * @return Builder<Task>
     */
    private function inScope(Project $project, Collection $milestones): Builder
    {
        return Task::query()->where('tasks.project_id', $project->getKey())
            ->whereIn('tasks.todo_id', Todo::query()->whereIn('milestone_id', $milestones->all())->select('id'));
    }

    /**
     * @param  Filter  $filter
     * @param  Collection<int, int>  $milestones
     * @return Builder<Task>
     */
    private function filtered(Project $project, User $viewer, array $filter, Collection $milestones): Builder
    {
        $person = isset($filter['person']) ? KanbanPerson::from($filter['person']) : null;
        $assignee = $person === KanbanPerson::ME ? $viewer->getKey() : ($filter['assigneeId'] ?? null);
        $label = $filter['labelId'] ?? null;

        return $this->inScope($project, $milestones)
            ->when($person === KanbanPerson::NONE, fn (Builder $query) => $query->whereNull('tasks.assigned_user_id'))
            ->when($person !== KanbanPerson::NONE && $assignee !== null, fn (Builder $query) => $query->where('tasks.assigned_user_id', $assignee))
            ->when($label !== null, fn (Builder $query) => $query->whereHas('labels', fn (Builder $labels) => $labels->whereKey($label)));
    }

    /** @param  Filter  $filter */
    private function isFiltering(array $filter): bool
    {
        return isset($filter['person']) || isset($filter['assigneeId']) || isset($filter['labelId']);
    }

    /**
     * @param  Builder<Task>  $tasks
     * @return Collection<string, Collection<int, int>> status => todo id => number
     */
    private function countByStatusAndTodo(Builder $tasks): Collection
    {
        return $tasks->toBase()->select(['tasks.status', 'tasks.todo_id'])->selectRaw('count(*) as total')
            ->groupBy('tasks.status', 'tasks.todo_id')
            ->get()
            ->groupBy('status')
            ->map(fn (Collection $rows): Collection => $rows->mapWithKeys(fn (object $row): array => [(int) $row->todo_id => (int) $row->total]));
    }

    /**
     * People who left the project but still have tasks here: the filter by person names them after the members.
     *
     * @return Models<int, User>
     */
    private function formerMembers(Project $project): Models
    {
        return User::query()
            ->whereIn('id', Task::query()->inProject($project->getKey())->whereNotNull('assigned_user_id')->select('assigned_user_id'))
            ->whereNotIn('id', $project->members()->toBase()->select('users.id'))
            ->orderBy('name')
            ->orderBy('id')
            ->get();
    }
}
