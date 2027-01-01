<?php

namespace Tests\Feature;

use App\Enums\ProjectRole;
use App\Enums\TaskStatus;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\Todo;
use App\Models\User;
use App\Support\StrongAuthentication;
use Illuminate\Support\Facades\DB;
use Nuwave\Lighthouse\Testing\MakesGraphQLRequests;
use PHPUnit\Framework\Attributes\Group;
use Tests\Concerns\CommittedData;
use Tests\TestCase;

/**
 * Two moves in one project at the same moment (Auftrag 144 A). The second waits for the lock on the project; what the
 * first one changed meanwhile must count for its place. On MariaDB (repeatable read) that only works when the second
 * reads nothing in its transaction before it has the lock, so the rows are really committed here (CommittedData).
 */
#[Group('mariadb')]
class MoveTaskAtTheSameTimeTest extends TestCase
{
    use CommittedData;
    use MakesGraphQLRequests;

    public function test_a_move_that_waited_for_the_lock_sees_what_the_other_one_changed(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite has no row locks. Run composer test:mariadb for this test.');
        }

        $member = User::factory()->create();
        $project = Project::factory()->withMember($member, ProjectRole::MEMBER)->create();
        $todo = Todo::factory()->for(Milestone::factory()->for($project))->create();
        [$moving, $stays] = [Task::factory()->for($todo)->create(['board_position' => 0]), Task::factory()->for($todo)->create(['board_position' => 1])];
        [$first, $neighbour, $last] = array_map(
            fn (int $place): Task => Task::factory()->for($todo)->create(['status' => TaskStatus::REVIEW, 'board_position' => $place]),
            [0, 1, 2],
        );

        config(['database.connections.second' => config('database.connections.'.DB::getDefaultConnection())]);
        $second = DB::connection('second');
        $done = false;

        // Just before this request gets the lock, the other one finishes: the neighbour leaves the column, the rest closes up.
        DB::connection()->beforeExecuting(function (string $sql) use (&$done, $second, $neighbour, $last): void {
            if (! $done && str_contains($sql, 'for update')) {
                $done = true;
                $second->table('tasks')->where('id', $neighbour->id)->update(['status' => 'planned', 'board_position' => 0]);
                $second->table('tasks')->where('id', $last->id)->update(['board_position' => 1]);
            }
        });

        try {
            $this->actingAs($member)
                ->withSession([StrongAuthentication::SESSION_KEY => (string) $member->id])
                ->withHeader('Referer', 'http://localhost');
            $this->graphQL(
                'mutation ($id: ID!, $a: ID!) { moveTask(id: $id, status: REVIEW, afterTaskId: $a) { boardPosition } }',
                ['id' => $moving->id, 'a' => $neighbour->id],
            )->assertJsonPath('data.moveTask.boardPosition', 0);
        } finally {
            DB::purge('second');
        }

        $this->assertTrue($done, 'the move did not lock the project');
        $review = Task::query()->where('status', 'review')->orderBy('board_position')->pluck('board_position', 'id')->map(fn ($p) => (int) $p)->all();
        $this->assertSame([$moving->id => 0, $first->id => 1, $last->id => 2], $review);
        $this->assertSame(0, (int) $stays->fresh()->board_position);
        $this->assertSame(TaskStatus::PLANNED, $neighbour->fresh()->status);
    }
}
