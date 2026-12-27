<?php

namespace Tests\Feature\GraphQL;

use App\Enums\TaskStatus;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\Todo;
use App\Services\Deletion;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * moveTask with a visible neighbour instead of an absolute place (Auftrag 144 A): the page shows only a part of a
 * column, the server finds the place.
 */
class MoveTaskBesideTest extends GraphQLTestCase
{
    private const MOVE = 'mutation ($id: ID!, $s: TaskStatus!, $p: Int, $a: ID, $b: ID) {
        moveTask(id: $id, status: $s, position: $p, afterTaskId: $a, beforeTaskId: $b) { id status boardPosition todo { id } }
    }';

    private Todo $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->other = Todo::factory()->for($this->milestone)->create();
    }

    /** @return list<Task> */
    private function column(TaskStatus $status, Todo ...$todos): array
    {
        $start = Task::query()->inProject($this->project->id)->where('status', $status->value)->count();
        $tasks = [];

        foreach (array_values($todos) as $index => $todo) {
            $tasks[] = Task::factory()->for($todo)->create(['status' => $status, 'board_position' => $start + $index]);
        }

        return $tasks;
    }

    /** @param array<string, mixed> $place */
    private function move(string $as, Task $task, string $status, array $place): TestResponse
    {
        return $this->as($as)->gql(self::MOVE, ['id' => $task->id, 's' => $status, ...$place]);
    }

    /**
     * The column holds exactly these tasks in this order, numbered from 0 without gaps.
     *
     * @param  list<Task>  $tasks
     */
    private function assertColumn(TaskStatus $status, array $tasks): void
    {
        $this->assertSame(
            array_map(fn (Task $task): int => $task->id, $tasks),
            Task::query()->inProject($this->project->id)->where('status', $status->value)->orderBy('board_position')->pluck('id')->all(),
        );
        $this->assertSame(
            array_keys($tasks),
            Task::query()->inProject($this->project->id)->where('status', $status->value)->orderBy('board_position')->pluck('board_position')->map(fn ($p) => (int) $p)->all(),
        );
    }

    public function test_hidden_tasks_between_the_visible_ones_keep_their_order(): void
    {
        // Open: task, h1, h2, visible, h3. The page shows only task and visible.
        [$h1, $h2, $visible, $h3] = $this->column(TaskStatus::OPEN, $this->todo, $this->other, $this->todo, $this->other);

        $this->move('member', $this->task, 'OPEN', ['a' => $visible->id])->assertJsonPath('data.moveTask.boardPosition', 3);
        $this->assertColumn(TaskStatus::OPEN, [$h1, $h2, $visible, $this->task, $h3]);

        $this->move('member', $this->task, 'OPEN', ['b' => $visible->id])->assertJsonPath('data.moveTask.boardPosition', 2);
        $this->assertColumn(TaskStatus::OPEN, [$h1, $h2, $this->task, $visible, $h3]);
    }

    public function test_before_the_first_and_after_the_last(): void
    {
        [$second, $third] = $this->column(TaskStatus::OPEN, $this->todo, $this->todo);

        $this->move('member', $third, 'OPEN', ['b' => $this->task->id])->assertJsonPath('data.moveTask.boardPosition', 0);
        $this->assertColumn(TaskStatus::OPEN, [$third, $this->task, $second]);

        $this->move('member', $third, 'OPEN', ['a' => $second->id])->assertJsonPath('data.moveTask.boardPosition', 2);
        $this->assertColumn(TaskStatus::OPEN, [$this->task, $second, $third]);
    }

    public function test_into_another_column_beside_a_task_of_another_todo_keeps_the_todo(): void
    {
        [$open] = $this->column(TaskStatus::OPEN, $this->todo);
        [$first, $second] = $this->column(TaskStatus::REVIEW, $this->other, $this->other);

        $this->move('member', $this->task, 'REVIEW', ['a' => $first->id])
            ->assertJsonPath('data.moveTask', ['id' => (string) $this->task->id, 'status' => 'REVIEW', 'boardPosition' => 1, 'todo' => ['id' => (string) $this->todo->id]]);

        $this->assertColumn(TaskStatus::REVIEW, [$first, $this->task, $second]);
        $this->assertColumn(TaskStatus::OPEN, [$open]);
    }

    public function test_into_done_sets_the_time_and_the_place(): void
    {
        [$done] = $this->column(TaskStatus::DONE, $this->todo);

        $this->move('member', $this->task, 'DONE', ['b' => $done->id])->assertJsonPath('data.moveTask.boardPosition', 0);

        $this->assertNotNull($this->task->fresh()->done_at);
        $this->assertColumn(TaskStatus::DONE, [$this->task, $done]);
    }

    /** @return array<string, array{string}> */
    public static function missingNeighbours(): array
    {
        return array_combine($kinds = ['deleted', 'trash', 'other column', 'other project', 'unknown', 'itself', 'not a number'], array_map(fn (string $kind): array => [$kind], $kinds));
    }

    #[DataProvider('missingNeighbours')]
    public function test_a_missing_neighbour_puts_the_task_first_in_its_own_todo(string $kind): void
    {
        [$foreignFirst, $own, $foreignSecond, $ownSecond] = $this->column(TaskStatus::REVIEW, $this->other, $this->todo, $this->other, $this->todo);
        $neighbour = $this->missingNeighbour($kind);

        foreach (['a', 'b'] as $side) {
            $this->move('member', $this->task, 'REVIEW', [$side => $neighbour])
                ->assertJsonMissingPath('errors')
                ->assertJsonPath('data.moveTask', ['id' => (string) $this->task->id, 'status' => 'REVIEW', 'boardPosition' => 1, 'todo' => ['id' => (string) $this->todo->id]]);
            $this->assertColumn(TaskStatus::REVIEW, [$foreignFirst, $this->task, $own, $foreignSecond, $ownSecond]);
        }
    }

    private function missingNeighbour(string $kind): int|string
    {
        if ($kind === 'other project') {
            return Task::factory()->for(Todo::factory()->for(Milestone::factory()->for(Project::factory())))->create(['status' => TaskStatus::REVIEW])->id;
        }

        if (in_array($kind, ['unknown', 'itself', 'not a number'], true)) {
            return ['unknown' => 999999, 'itself' => $this->task->id, 'not a number' => 'x'][$kind];
        }

        $neighbour = Task::factory()->for($this->other)->create(['status' => $kind === 'other column' ? TaskStatus::PLANNED : TaskStatus::REVIEW, 'board_position' => 4]);

        if ($kind === 'deleted') {
            $neighbour->forceDelete();
        } elseif ($kind === 'trash') {
            $this->actingAs($this->users['owner']);
            app(Deletion::class)->delete($neighbour);
        }

        return $neighbour->id;
    }

    public function test_a_missing_neighbour_without_a_task_of_the_todo_there_puts_it_first_in_the_column(): void
    {
        [$first, $second] = $this->column(TaskStatus::REVIEW, $this->other, $this->other);

        $this->move('member', $this->task, 'REVIEW', ['a' => 999999])->assertJsonPath('data.moveTask.boardPosition', 0);

        $this->assertColumn(TaskStatus::REVIEW, [$this->task, $first, $second]);
    }

    public function test_a_neighbour_does_not_open_the_move_to_anyone_else(): void
    {
        [$neighbour] = $this->column(TaskStatus::REVIEW, $this->other);
        $foreign = Task::factory()->for(Todo::factory()->for(Milestone::factory()->for(Project::factory())))->create();

        // No task.move in the project: refused, with a neighbour of the project, of another one and with an unknown id alike.
        foreach (['stranger', 'lesend'] as $person) {
            foreach ([$neighbour->id, $foreign->id, 999999] as $id) {
                $this->assertUnauthorized($this->move($person, $this->task, 'REVIEW', ['a' => $id]));
            }
        }

        $this->assertSame(TaskStatus::OPEN, $this->task->fresh()->status);
        $this->assertColumn(TaskStatus::REVIEW, [$neighbour]);
    }

    public function test_exactly_one_of_the_three_places(): void
    {
        [$neighbour] = $this->column(TaskStatus::OPEN, $this->todo);
        $id = $neighbour->id;

        foreach ([[], ['p' => null, 'a' => null, 'b' => null], ['p' => 0, 'a' => $id], ['a' => $id, 'b' => $id], ['p' => 0, 'a' => $id, 'b' => $id]] as $place) {
            $this->move('member', $this->task, 'REVIEW', $place)->assertGraphQLValidationKeys(['position']);
        }

        $this->move('member', $this->task, 'REVIEW', ['p' => -1])->assertGraphQLValidationKeys(['position']);
        $this->assertColumn(TaskStatus::OPEN, [$this->task, $neighbour]);
    }

    public function test_the_old_call_with_a_position_still_works(): void
    {
        [$first, $second] = $this->column(TaskStatus::REVIEW, $this->other, $this->other);

        // As an open page from before sends it: position required in its own operation.
        $this->as('member')->gql(
            'mutation ($id: ID!, $s: TaskStatus!, $p: Int!) { moveTask(id: $id, status: $s, position: $p) { status boardPosition } }',
            ['id' => $this->task->id, 's' => 'REVIEW', 'p' => 1],
        )->assertJsonPath('data.moveTask', ['status' => 'REVIEW', 'boardPosition' => 1]);

        $this->assertColumn(TaskStatus::REVIEW, [$first, $this->task, $second]);
    }
}
