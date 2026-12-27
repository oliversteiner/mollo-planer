<?php

namespace Tests\Feature\GraphQL;

use App\Enums\ReleaseStatus;
use App\Enums\TaskStatus;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\Todo;
use App\Services\Deletion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;

/**
 * The board of a large project (Auftrag 144 B, docs/ux-kanban.md §13): milestones in scope, filter, numbers of every
 * column, rows per todo and only the cards the page shows. On MariaDB too: the numbers of the cards in groups come
 * from a window function.
 */
#[Group('mariadb')]
class KanbanBoardTest extends GraphQLTestCase
{
    private const BOARD = 'query ($p: ID!, $f: KanbanFilterInput, $g: Boolean!, $c: [KanbanColumnInput!]) {
        kanbanBoard(projectId: $p, filter: $f, grouped: $g, columns: $c) {
            milestoneCount total scopeTotal grouped formerMembers { name }
            columns {
                status total scopeTotal todoTotal
                tasks { id }
                todos { total todo { id title milestone { id title release { version status } } } tasks { id } }
            }
        }
    }';

    private const CARDS = 'query ($p: ID!, $f: KanbanFilterInput, $s: TaskStatus!, $t: ID, $o: Int!, $n: Int) {
        kanbanCards(projectId: $p, filter: $f, status: $s, todoId: $t, offset: $o, first: $n) { total remaining tasks { id } }
    }';

    private Milestone $released;

    private Todo $releasedTodo;

    private Todo $second;

    private int $place = 100;

    protected function setUp(): void
    {
        parent::setUp();

        // In the order of the project: 1.0 (released), the milestone of the base class (no version), 2.0 (planned).
        $this->milestone->update(['title' => 'Backlog']);
        $this->released = Milestone::factory()->for($this->project)->create(['title' => 'First']);
        $this->releasedTodo = Todo::factory()->for($this->released)->create();
        $planned = Milestone::factory()->for($this->project)->create(['title' => 'Second', 'release_version' => '2.0', 'release_status' => ReleaseStatus::PLANNED]);
        $this->second = Todo::factory()->for($planned)->create();

        // Past the observer, which puts a new milestone last.
        foreach ([$this->released, $this->milestone, $planned] as $position => $milestone) {
            Milestone::query()->whereKey($milestone->id)->toBase()->update(['position' => $position]);
        }
    }

    /** @param  array<string, mixed>  $attributes */
    private function task(Todo $todo, TaskStatus $status = TaskStatus::OPEN, array $attributes = []): Task
    {
        $task = Task::factory()->for($todo)->create(['status' => $status, 'board_position' => $this->place++, ...($status === TaskStatus::DONE ? ['commit' => 'none'] : [])]);

        // Past the observer, which sets done_at itself.
        if ($attributes !== []) {
            Task::query()->whereKey($task->id)->toBase()->update($attributes);
        }

        return $task;
    }

    private function release(): void
    {
        $this->released->forceFill(['release_version' => '1.0', 'release_status' => ReleaseStatus::RELEASED])->save();
    }

    /**
     * @param  array<string, mixed>  $filter
     * @param  list<array<string, mixed>>  $columns
     * @return array<string, mixed>|null
     */
    private function board(array $filter = [], bool $grouped = true, array $columns = [], string $as = 'member', ?Project $project = null): ?array
    {
        $response = $this->as($as)->gql(self::BOARD, ['p' => ($project ?? $this->project)->id, 'f' => $filter, 'g' => $grouped, 'c' => $columns]);
        $response->assertJsonMissingPath('errors');
        $board = $response->json('data.kanbanBoard');

        return $board === null ? null : [...$board, 'columns' => collect($board['columns'])->keyBy('status')->all()];
    }

    /**
     * @param  array<string, mixed>  $variables
     * @return array{total: int, remaining: int, tasks: list<int>}|null
     */
    private function cards(string $status, array $variables = [], string $as = 'member'): ?array
    {
        $response = $this->as($as)->gql(self::CARDS, ['p' => $this->project->id, 's' => $status, 'o' => 0, ...$variables]);
        $response->assertJsonMissingPath('errors');
        $cards = $response->json('data.kanbanCards');

        return $cards === null ? null : [...$cards, 'tasks' => $this->ids($cards['tasks'])];
    }

    /**
     * @param  list<array{id: string}>|null  $tasks
     * @return list<int>|null
     */
    private function ids(?array $tasks): ?array
    {
        return $tasks === null ? null : array_map(fn (array $task): int => (int) $task['id'], $tasks);
    }

    /** @return list<int> */
    private static function idsOf(Task ...$tasks): array
    {
        return array_map(fn (Task $task): int => $task->id, array_values($tasks));
    }

    public function test_unreleased_milestones_are_the_default_and_one_without_a_version_counts_as_unreleased(): void
    {
        $this->task($this->releasedTodo, TaskStatus::DONE);
        $this->task($this->second);
        $this->release();

        $board = $this->board();
        $this->assertSame([2, 2, 2], [$board['milestoneCount'], $board['total'], $board['scopeTotal']]);

        $all = $this->board(['scope' => 'ALL']);
        $this->assertSame([3, 3], [$all['milestoneCount'], $all['total']]);

        $one = $this->board(['milestoneId' => $this->released->id]);
        $this->assertSame([1, 1], [$one['milestoneCount'], $one['total']]);
    }

    public function test_without_a_released_milestone_unreleased_is_everything(): void
    {
        $this->task($this->releasedTodo);

        $this->assertSame($this->board(['scope' => 'ALL']), $this->board(['scope' => 'UNRELEASED']));
    }

    public function test_all_six_columns_have_their_numbers_and_a_closed_one_only_them(): void
    {
        $idea = $this->task($this->todo, TaskStatus::IDEA);
        $this->task($this->second, TaskStatus::IDEA);

        $columns = $this->board()['columns'];
        $this->assertSame(['IDEA', 'PLANNED', 'OPEN', 'IN_PROGRESS', 'REVIEW', 'DONE'], array_keys($columns));
        $this->assertSame([2, 2], [$columns['IDEA']['total'], $columns['IDEA']['todoTotal']]);
        $this->assertSame([$idea->id], $this->ids($columns['IDEA']['todos'][0]['tasks']));

        $closed = $this->board(columns: [['status' => 'IDEA', 'closed' => true], ['status' => 'DONE', 'closed' => true]])['columns'];
        $this->assertSame(['status' => 'IDEA', 'total' => 2, 'scopeTotal' => 2, 'todoTotal' => 0, 'tasks' => null, 'todos' => []], $closed['IDEA']);
        $this->assertNull($closed['DONE']['tasks']);
        $this->assertCount(1, $closed['OPEN']['todos']);
    }

    public function test_person_and_label_filter_together_and_the_numbers_without_them_stay(): void
    {
        $label = Label::factory()->for($this->project)->create();
        $mine = ['assigned_user_id' => $this->users['member']->id];
        $both = $this->task($this->todo, TaskStatus::OPEN, $mine);
        $both->labels()->attach($label);
        $this->task($this->second, TaskStatus::OPEN, $mine);
        $labelOnly = $this->task($this->second, TaskStatus::REVIEW);
        $labelOnly->labels()->attach($label);

        $me = $this->board(['person' => 'ME']);
        $this->assertSame([2, 4], [$me['total'], $me['scopeTotal']]);
        $this->assertSame([2, 3], [$me['columns']['OPEN']['total'], $me['columns']['OPEN']['scopeTotal']]);
        $this->assertSame([0, 1, 0, []], [$me['columns']['REVIEW']['total'], $me['columns']['REVIEW']['scopeTotal'], $me['columns']['REVIEW']['todoTotal'], $me['columns']['REVIEW']['todos']]);

        $this->assertSame($me, $this->board(['assigneeId' => $this->users['member']->id]));
        $this->assertSame(2, $this->board(['person' => 'NONE'])['total']);
        $this->assertSame(2, $this->board(['labelId' => $label->id])['total']);

        $together = $this->board(['person' => 'ME', 'labelId' => $label->id]);
        $this->assertSame([1, 4], [$together['total'], $together['scopeTotal']]);
        // A todo without a matching task has no row.
        $this->assertSame([(string) $this->todo->id], array_column(array_column($together['columns']['OPEN']['todos'], 'todo'), 'id'));
    }

    public function test_done_is_a_flat_list_by_the_time_of_finishing(): void
    {
        $at = fn (string $time): array => ['done_at' => Carbon::parse($time)];
        $old = $this->task($this->todo, TaskStatus::DONE, $at('2026-12-01 10:00'));
        $new = $this->task($this->second, TaskStatus::DONE, $at('2026-12-20 10:00'));
        $before = $this->task($this->todo, TaskStatus::DONE, ['done_at' => null]);
        $sameOld = $this->task($this->second, TaskStatus::DONE, $at('2026-12-01 10:00'));

        $done = $this->board()['columns']['DONE'];
        $this->assertSame(self::idsOf($new, $sameOld, $old, $before), $this->ids($done['tasks']));
        $this->assertSame([], $done['todos']);

        $this->assertSame(['total' => 4, 'remaining' => 1, 'tasks' => self::idsOf($sameOld, $old)], $this->cards('DONE', ['o' => 1, 'n' => 2]));
    }

    public function test_pages_and_what_is_left(): void
    {
        $open = [$this->task, ...array_map(fn (): Task => $this->task($this->todo), range(1, 34))];
        $done = array_map(fn (int $i): Task => $this->task($this->second, TaskStatus::DONE, ['done_at' => Carbon::parse('2026-12-01')->addHours($i)]), range(1, 23));

        $board = $this->board(grouped: false);
        $this->assertFalse($board['grouped']);
        $this->assertSame(self::idsOf(...array_slice($open, 0, 30)), $this->ids($board['columns']['OPEN']['tasks']));
        $this->assertCount(20, $board['columns']['DONE']['tasks']);
        $this->assertSame([35, 23], [$board['columns']['OPEN']['total'], $board['columns']['DONE']['total']]);

        $this->assertSame(['total' => 35, 'remaining' => 0, 'tasks' => self::idsOf(...array_slice($open, 30))], $this->cards('OPEN', ['o' => 30]));
        $this->assertSame(['total' => 23, 'remaining' => 0, 'tasks' => self::idsOf($done[2], $done[1], $done[0])], $this->cards('DONE', ['o' => 20]));

        // A reload brings what was loaded.
        $this->assertCount(35, $this->board(grouped: false, columns: [['status' => 'OPEN', 'first' => 60]])['columns']['OPEN']['tasks']);
    }

    public function test_rows_follow_the_project_and_only_the_first_brings_its_cards(): void
    {
        $this->release();
        $later = Todo::factory()->for($this->milestone)->create();
        $empty = Todo::factory()->for($this->milestone)->create();
        // On the board the second milestone comes first; the rows still follow the project.
        $this->task->forceFill(['board_position' => 500])->save();
        $second = [$this->task($this->second), $this->task($this->second)];
        $laterTask = $this->task($later);

        $board = $this->board();
        $rows = $board['columns']['OPEN']['todos'];
        $this->assertTrue($board['grouped']);
        $this->assertSame([$this->todo->id, $later->id, $this->second->id], array_map(fn (array $row): int => (int) $row['todo']['id'], $rows));
        $this->assertSame([1, 1, 2], array_column($rows, 'total'));
        $this->assertSame([[$this->task->id], null, null], array_map(fn (array $row): ?array => $this->ids($row['tasks']), $rows));
        $this->assertSame(['version' => '2.0', 'status' => 'PLANNED'], $rows[2]['todo']['milestone']['release']);
        $this->assertNull($board['columns']['OPEN']['tasks']);
        $this->assertNotContains((string) $empty->id, array_column(array_column($rows, 'todo'), 'id'));

        // Opened todos come with a reload, with as many cards as asked for.
        $reload = $this->board(columns: [['status' => 'OPEN', 'todos' => [['id' => $this->second->id, 'first' => 1], ['id' => $later->id]]]])['columns']['OPEN']['todos'];
        $this->assertSame([[$this->task->id], [$laterTask->id], [$second[0]->id]], array_map(fn (array $row): ?array => $this->ids($row['tasks']), $reload));

        $this->assertSame(['total' => 2, 'remaining' => 0, 'tasks' => self::idsOf(...$second)], $this->cards('OPEN', ['t' => $this->second->id]));

        // Only some of the rows at first, the number of all of them stays.
        $short = $this->board(columns: [['status' => 'OPEN', 'todoRows' => 2]])['columns']['OPEN'];
        $this->assertSame([3, 2], [$short['todoTotal'], count($short['todos'])]);
    }

    public function test_a_single_todo_in_scope_needs_no_rows(): void
    {
        $board = $this->board(['milestoneId' => $this->milestone->id]);

        $this->assertFalse($board['grouped']);
        $this->assertSame([$this->task->id], $this->ids($board['columns']['OPEN']['tasks']));
    }

    public function test_the_trash_counts_nowhere(): void
    {
        $gone = $this->task($this->todo);
        $this->actingAs($this->users['owner']);
        app(Deletion::class)->delete($gone);
        app(Deletion::class)->delete($this->second->milestone);

        $board = $this->board();
        $this->assertSame([2, 1], [$board['milestoneCount'], $board['total']]);
        $this->assertSame([$this->task->id], $this->cards('OPEN')['tasks']);
    }

    public function test_a_project_out_of_sight_and_a_foreign_milestone_reveal_nothing(): void
    {
        $foreign = Task::factory()->for(Todo::factory()->for(Milestone::factory()->for(Project::factory())))->create();

        $this->assertNull($this->board(as: 'stranger'));
        $this->assertNull($this->cards('OPEN', as: 'stranger'));
        $this->assertNull($this->board(project: (new Project)->forceFill(['id' => 999999])));

        $unknown = $this->board(['milestoneId' => 999999]);
        $this->assertSame([0, 0, 0], [$unknown['milestoneCount'], $unknown['total'], $unknown['scopeTotal']]);
        $this->assertSame($unknown, $this->board(['milestoneId' => $foreign->todo->milestone_id]));
        $this->assertSame(['total' => 0, 'remaining' => 0, 'tasks' => []], $this->cards('OPEN', ['f' => ['milestoneId' => $foreign->todo->milestone_id]]));
        $this->assertSame(['total' => 0, 'remaining' => 0, 'tasks' => []], $this->cards('OPEN', ['t' => $foreign->todo_id]));
    }

    public function test_former_members_with_tasks_here_are_named(): void
    {
        $this->task($this->todo, TaskStatus::OPEN, ['assigned_user_id' => $this->users['stranger']->id]);
        $this->task($this->todo, TaskStatus::OPEN, ['assigned_user_id' => $this->users['member']->id]);

        $this->assertSame([['name' => 'Eva Stranger']], $this->board()['formerMembers']);
    }

    public function test_the_number_of_queries_does_not_grow_with_the_project(): void
    {
        $small = $this->countQueries();
        $columns = [];

        foreach (range(1, 12) as $ignored) {
            $milestone = Milestone::factory()->for($this->project)->create();

            foreach (range(1, 3) as $number) {
                $todo = Todo::factory()->for($milestone)->create();
                $columns[] = ['id' => $todo->id];
                Task::query()->insert(array_map(fn (int $i): array => [
                    'todo_id' => $todo->id, 'project_id' => $this->project->id, 'title' => "Task $number.$i", 'board_position' => $this->place++,
                    'status' => TaskStatus::cases()[$i % 6]->value, 'done_at' => $i % 6 === 5 ? now()->subMinutes($i) : null,
                    'assigned_user_id' => $this->users[$i % 2 ? 'member' : 'owner']->id,
                ], range(0, 11)));
            }
        }

        $this->assertSame(433, $this->board(['scope' => 'ALL'])['total']);
        $large = $this->countQueries(array_map(fn (string $status): array => ['status' => $status, 'todos' => $columns], ['OPEN', 'REVIEW']));

        $this->assertLessThanOrEqual($small + 4, $large, 'only the relations that the small project does not have may add a query each');
        $this->assertLessThanOrEqual(30, $large);
    }

    /** @param  list<array<string, mixed>>  $columns */
    private function countQueries(array $columns = []): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $card = '{ id title status commentCount labels { id name color } assignee { id name isAgent } todo { id title } viewerCanUpdate viewerCanDelete }';
        $this->as('member')->gql('query ($p: ID!, $c: [KanbanColumnInput!]) { kanbanBoard(projectId: $p, columns: $c) { total columns { total tasks '.$card.' todos { todo { id title milestone { id title release { version } } } tasks '.$card.' } } } }', ['p' => $this->project->id, 'c' => $columns])
            ->assertJsonMissingPath('errors');
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    }
}
