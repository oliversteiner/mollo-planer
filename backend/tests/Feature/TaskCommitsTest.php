<?php

namespace Tests\Feature;

use App\Enums\ReleaseStatus;
use App\Enums\TaskStatus;
use App\Mcp\Servers\MolloPlanerServer;
use App\Models\Task;
use App\Models\TaskCommit;
use App\Planer\Export;
use App\Planer\Import;
use App\Planer\ImportMode;
use App\Services\Deletion;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Feature\GraphQL\GraphQLTestCase;
use Tests\McpTools;

/**
 * Several commits per task (Auftrag 48): the migration of the old column, the plan file (commits, the old commit as
 * text, both, invalid values), update_tasks (commits, add_commit, the old commit), GraphQL, rights and the trash.
 */
class TaskCommitsTest extends GraphQLTestCase
{
    private const MIGRATION = 'database/migrations/2026_12_14_120000_create_task_commits_table.php';

    protected function setUp(): void
    {
        parent::setUp();

        $this->task->forceFill(['status' => TaskStatus::DONE])->save();
    }

    /** @return list<string> */
    private function shas(Task $task): array
    {
        return TaskCommit::query()->where('task_id', $task->id)->orderBy('position')->pluck('sha')->all();
    }

    /**
     * @param  array<string, mixed>  $task
     * @return array<string, mixed>
     */
    private function excerpt(array $task): array
    {
        return [
            'format' => 'planer-v2',
            'excerpt' => true,
            'milestones' => [['id' => "m-{$this->milestone->id}", 'todos' => [['id' => "t-{$this->todo->id}", 'tasks' => [['id' => "k-{$this->task->id}", ...$task]]]]]],
        ];
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function import(array $document): mixed
    {
        return app(Import::class)->run($this->project, $document, ImportMode::Partial, false, false, $this->users['owner']);
    }

    /**
     * @param  list<array<string, mixed>>  $tasks
     */
    private function updateTasks(array $tasks): mixed
    {
        return MolloPlanerServer::actingAs($this->users['owner'])
            ->tool(McpTools::of('update_tasks'), ['project_id' => (string) $this->project->id, 'tasks' => $tasks]);
    }

    public function test_the_migration_moves_one_hash_two_hashes_and_none(): void
    {
        $one = $this->task;
        $two = Task::factory()->for($this->todo)->create(['status' => TaskStatus::DONE]);
        $none = Task::factory()->for($this->todo)->create(['status' => TaskStatus::DONE]);
        $empty = Task::factory()->for($this->todo)->create();

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION]);
        DB::table('tasks')->where('id', $one->id)->update(['commit' => 'ABC1234']);
        DB::table('tasks')->where('id', $two->id)->update(['commit' => 'abc1234, def5678']);
        DB::table('tasks')->where('id', $none->id)->update(['commit' => 'none']);
        Artisan::call('migrate', ['--path' => self::MIGRATION]);

        $this->assertSame(['abc1234'], $this->shas($one));
        $this->assertSame(['abc1234', 'def5678'], $this->shas($two));
        $this->assertSame([], $this->shas($none));
        $this->assertTrue(Task::find($none->id)->without_commit);
        $this->assertSame(['none'], Task::find($none->id)->commitEntries());
        $this->assertSame([], Task::find($empty->id)->commitEntries());
        // The old column stays as it was: nothing is lost.
        $this->assertSame('abc1234, def5678', DB::table('tasks')->where('id', $two->id)->value('commit'));
    }

    public function test_the_export_writes_commits_and_an_import_with_two_keeps_both(): void
    {
        $this->task->setCommitList(['abc1234', 'def5678']);
        $this->task->save();

        $document = app(Export::class)->document($this->project->fresh());
        $exported = $document['milestones'][0]['todos'][0]['tasks'][0];
        $this->assertSame(['abc1234', 'def5678'], $exported['commits']);
        $this->assertArrayNotHasKey('commit', $exported);

        $result = app(Import::class)->run($this->project, $document, ImportMode::Full, false, false, $this->users['owner']);
        $this->assertTrue($result->ok(), json_encode($result->errors));
        $this->assertSame(['abc1234', 'def5678'], $this->shas($this->task));
    }

    public function test_the_import_reads_the_old_commit_as_text_and_splits_it(): void
    {
        $this->assertTrue($this->import($this->excerpt(['commit' => 'abc1234, def5678']))->ok());
        $this->assertSame(['abc1234', 'def5678'], $this->shas($this->task));

        $this->assertTrue($this->import($this->excerpt(['commit' => '1234567,7654321']))->ok());
        $this->assertSame(['1234567', '7654321'], $this->shas($this->task));
    }

    public function test_with_both_fields_commits_counts_with_a_warning(): void
    {
        $result = $this->import($this->excerpt(['commits' => ['abc1234'], 'commit' => 'def5678']));

        $this->assertTrue($result->ok());
        $this->assertSame(['abc1234'], $this->shas($this->task));
        $this->assertSame('milestones[0].todos[0].tasks[0].commit', $result->warnings[0]['path']);
    }

    public function test_an_invalid_commit_is_an_error_with_its_path(): void
    {
        $result = $this->import($this->excerpt(['commits' => ['abc1234', 'xyz']]));

        $this->assertFalse($result->ok());
        $this->assertSame('milestones[0].todos[0].tasks[0].commits[1]', $result->errors[0]['path']);
        $this->assertSame([], $this->shas($this->task));

        $mixed = $this->import($this->excerpt(['commits' => ['none', 'abc1234']]));
        $this->assertFalse($mixed->ok());
        $this->assertSame('milestones[0].todos[0].tasks[0].commits', $mixed->errors[0]['path']);
    }

    public function test_update_tasks_replaces_adds_and_takes_the_old_field(): void
    {
        $this->updateTasks([['id' => "k-{$this->task->id}", 'commits' => ['abc1234', 'def5678']]])->assertOk();
        $this->assertSame(['abc1234', 'def5678'], $this->shas($this->task));

        $this->updateTasks([['id' => "k-{$this->task->id}", 'add_commit' => '1234567']])->assertOk()
            ->assertSee('"commits":[["abc1234","def5678"],["abc1234","def5678","1234567"]]');
        $this->assertSame(['abc1234', 'def5678', '1234567'], $this->shas($this->task));

        // The same hash again changes nothing and is no error.
        $this->updateTasks([['id' => "k-{$this->task->id}", 'add_commit' => 'ABC1234']])->assertOk()->assertSee('"unchanged":1');
        $this->assertSame(['abc1234', 'def5678', '1234567'], $this->shas($this->task));

        // The old field replaces the list by its value.
        $this->updateTasks([['id' => "k-{$this->task->id}", 'commit' => 'none']])->assertOk();
        $this->assertSame([], $this->shas($this->task));
        $this->assertTrue($this->task->fresh()->without_commit);

        // add_commit takes the place of none.
        $this->updateTasks([['id' => "k-{$this->task->id}", 'add_commit' => 'fedcba9']])->assertOk();
        $this->assertSame(['fedcba9'], $this->shas($this->task));
        $this->assertFalse($this->task->fresh()->without_commit);

        $this->updateTasks([['id' => "k-{$this->task->id}", 'commit' => null]])->assertOk();
        $this->assertSame([], $this->task->fresh()->commitEntries());
    }

    public function test_a_done_task_in_a_released_version_needs_a_commit_or_none(): void
    {
        $this->task->setCommitList(['abc1234', 'def5678']);
        $this->task->save();
        $this->milestone->forceFill(['release_version' => '1.0', 'release_status' => ReleaseStatus::RELEASED])->save();

        $this->updateTasks([['id' => "k-{$this->task->id}", 'commits' => []]])->assertHasErrors();
        $this->updateTasks([['id' => "k-{$this->task->id}", 'commits' => ['abc1234']]])->assertOk();
        $this->assertSame(['abc1234'], $this->shas($this->task));
    }

    public function test_graphql_adds_and_removes_with_the_right_to_edit_the_task_only(): void
    {
        $this->as('manager')->gql('mutation ($id: ID!) { addTaskCommit(id: $id, sha: "ABC1234") { commits withoutCommit commit } }', ['id' => $this->task->id])
            ->assertJsonPath('data.addTaskCommit.commits', ['abc1234'])
            ->assertJsonPath('data.addTaskCommit.withoutCommit', false);
        $this->as('manager')->gql('mutation ($id: ID!) { addTaskCommit(id: $id, sha: "def5678") { commits commit } }', ['id' => $this->task->id])
            ->assertJsonPath('data.addTaskCommit.commits', ['abc1234', 'def5678'])
            ->assertJsonPath('data.addTaskCommit.commit', 'abc1234, def5678');
        $this->as('manager')->gql('mutation ($id: ID!) { removeTaskCommit(id: $id, sha: "abc1234") { commits } }', ['id' => $this->task->id])
            ->assertJsonPath('data.removeTaskCommit.commits', ['def5678']);

        $this->as('manager')->gql('mutation ($id: ID!) { addTaskCommit(id: $id, sha: "not a hash") { commits } }', ['id' => $this->task->id])
            ->assertGraphQLValidationKeys(['input.commit']);
        $this->as('stranger')->gql('mutation ($id: ID!) { addTaskCommit(id: $id, sha: "1234567") { commits } }', ['id' => $this->task->id])
            ->assertGraphQLErrorMessage('You are not allowed to do this.');

        $this->assertSame(['def5678'], $this->shas($this->task));
    }

    public function test_a_hash_must_be_hex_but_an_old_value_that_is_not_does_not_block_the_task(): void
    {
        // New entries: letters beyond f are refused on every way in, nothing is stored.
        $this->as('manager')->gql('mutation ($id: ID!) { addTaskCommit(id: $id, sha: "xyz12xy") { commits } }', ['id' => $this->task->id])
            ->assertGraphQLValidationKeys(['input.commit']);
        $this->assertFalse($this->import($this->excerpt(['commits' => ['xyz12xy']]))->ok());
        $this->updateTasks([['id' => "k-{$this->task->id}", 'add_commit' => 'xyz12xy']])->assertHasErrors();
        $this->assertSame([], $this->shas($this->task));

        // An old value on PROD (written when a-z was allowed) stays; changing status or title does not check it again.
        TaskCommit::query()->create(['task_id' => $this->task->id, 'sha' => 'xyz12xy', 'position' => 0]);
        $task = Task::query()->findOrFail($this->task->id);
        $task->forceFill(['status' => TaskStatus::REVIEW, 'title' => 'New title'])->save();
        $this->assertSame(['xyz12xy'], $this->shas($this->task));

        // A new entry next to it is checked, the old one still is not.
        $task = Task::query()->findOrFail($this->task->id);
        $task->addCommit('abc1234');
        $task->save();
        $this->assertSame(['xyz12xy', 'abc1234'], $this->shas($this->task));

        $task = Task::query()->findOrFail($this->task->id);
        $task->addCommit('xyz98xy');
        $this->expectException(ValidationException::class);
        $task->save();
    }

    public function test_the_short_and_the_long_form_of_a_hash_are_one_commit(): void
    {
        $gql = 'mutation ($id: ID!, $sha: String!) { addTaskCommit(id: $id, sha: $sha) { commits } }';

        $this->as('manager')->gql($gql, ['id' => $this->task->id, 'sha' => '8340d98']);
        $this->as('manager')->gql($gql, ['id' => $this->task->id, 'sha' => '8340d98']);
        $this->as('manager')->gql($gql, ['id' => $this->task->id, 'sha' => '8340d98aabbccdd'])
            ->assertJsonPath('data.addTaskCommit.commits', ['8340d98']);
        $this->updateTasks([['id' => "k-{$this->task->id}", 'add_commit' => '8340D98AABB']])->assertOk();

        $this->assertSame(['8340d98'], $this->shas($this->task));
    }

    public function test_a_task_keeps_its_commits_through_the_trash_and_loses_them_when_purged(): void
    {
        $this->task->setCommitList(['abc1234', 'def5678']);
        $this->task->save();
        $deletion = app(Deletion::class);

        $deletion->delete($this->task);
        $deletion->restore(Task::onlyTrashed()->find($this->task->id)->deletion_id, $this->users['owner']);
        $this->assertSame(['abc1234', 'def5678'], $this->shas($this->task));

        Task::find($this->task->id)->forceDelete();
        $this->assertSame(0, TaskCommit::query()->where('task_id', $this->task->id)->count());
    }

    public function test_adding_and_removing_by_graphql_counts_once_each(): void
    {
        $revision = (int) $this->project->fresh()->planer_revision;

        $this->as('manager')->gql('mutation ($id: ID!) { addTaskCommit(id: $id, sha: "abc1234") { id } }', ['id' => $this->task->id]);
        $this->assertSame($revision + 1, (int) $this->project->fresh()->planer_revision);

        $this->as('manager')->gql('mutation ($id: ID!) { addTaskCommit(id: $id, sha: "abc1234") { id } }', ['id' => $this->task->id]);
        $this->assertSame($revision + 1, (int) $this->project->fresh()->planer_revision, 'the same hash again changes nothing');

        $this->as('manager')->gql('mutation ($id: ID!) { removeTaskCommit(id: $id, sha: "abc1234") { id } }', ['id' => $this->task->id]);
        $this->assertSame($revision + 2, (int) $this->project->fresh()->planer_revision);

        $this->as('manager')->gql('mutation ($id: ID!) { addTaskCommit(id: $id, sha: "xyz") { id } }', ['id' => $this->task->id])
            ->assertGraphQLValidationKeys(['input.commit']);
        $this->assertSame($revision + 2, (int) $this->project->fresh()->planer_revision, 'a refused hash counts nothing');
    }

    public function test_a_changed_list_alone_counts_for_the_plan(): void
    {
        $revision = (int) $this->project->fresh()->planer_revision;

        $task = Task::query()->with('commitRows')->find($this->task->id);
        $task->addCommit('abc1234');
        $task->save();

        $this->assertGreaterThan($revision, (int) $this->project->fresh()->planer_revision);
    }
}
