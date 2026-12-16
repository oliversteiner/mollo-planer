<?php

namespace Tests\Feature;

use App\Enums\TaskStatus;
use App\Mcp\Servers\MolloPlanerServer;
use App\Models\Task;
use App\Support\CommitValue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\GraphQL\GraphQLTestCase;
use Tests\McpTools;

/**
 * Auftrag 87: «None», « none », «NONE» and a hash in capitals are accepted and stored as `none` and a lower-case
 * hash, in the same way through GraphQL, update_tasks and the import of a plan.
 */
class CommitNormalizationTest extends GraphQLTestCase
{
    /** @return array<string, array{0: string, 1: string}> */
    public static function typed(): array
    {
        return [
            'capital first letter' => ['None', 'none'],
            'all capitals' => ['NONE', 'none'],
            'spaces around' => ['  none ', 'none'],
            'hash in capitals' => ['ABC1234', 'abc1234'],
            'hash with spaces' => [' AbC1234ef ', 'abc1234ef'],
            'already right' => ['abc1234', 'abc1234'],
        ];
    }

    private function doneTask(): Task
    {
        return Task::factory()->for($this->todo)->create(['status' => TaskStatus::DONE]);
    }

    #[DataProvider('typed')]
    public function test_graphql_stores_the_normalised_form(string $typed, string $stored): void
    {
        $task = $this->doneTask();

        $this->as('manager')->gql('mutation ($id: ID!, $commit: String) { updateTask(id: $id, input: {commit: $commit}) { commit } }', ['id' => $task->id, 'commit' => $typed])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.updateTask.commit', $stored);
        $this->assertSame($stored, $task->fresh()->commit);
    }

    #[DataProvider('typed')]
    public function test_update_tasks_stores_the_normalised_form(string $typed, string $stored): void
    {
        $task = $this->doneTask();

        MolloPlanerServer::actingAs($this->users['manager'])->tool(McpTools::of('update_tasks'), ['project_id' => (string) $this->project->id, 'tasks' => [['id' => "k-{$task->id}", 'commit' => $typed]]])->assertOk();

        $this->assertSame($stored, $task->fresh()->commit);
    }

    #[DataProvider('typed')]
    public function test_a_plan_import_stores_the_normalised_form(string $typed, string $stored): void
    {
        $task = $this->doneTask();

        MolloPlanerServer::actingAs($this->users['manager'])->tool(McpTools::of('import_plan'), ['project_id' => (string) $this->project->id, 'mode' => 'partial', 'document' => [
            'format' => 'planer-v2',
            'milestones' => [['id' => "m-{$this->milestone->id}", 'todos' => [['id' => "t-{$this->todo->id}", 'tasks' => [['id' => "k-{$task->id}", 'commit' => $typed]]]]]],
        ]])->assertOk();

        $this->assertSame($stored, $task->fresh()->commit);
    }

    public function test_none_is_still_refused_for_a_task_that_is_not_done(): void
    {
        $this->as('manager')->gql('mutation ($id: ID!) { updateTask(id: $id, input: {commit: "None"}) { commit } }', ['id' => $this->task->id])
            ->assertGraphQLValidationKeys(['input.commit']);
        $this->assertNull($this->task->fresh()->commit);
    }

    public function test_a_wrong_entry_stays_an_error_with_a_message_that_says_what_is_allowed(): void
    {
        $task = $this->doneTask();

        $this->as('manager')->gql('mutation ($id: ID!) { updateTask(id: $id, input: {commit: "nichts"}) { commit } }', ['id' => $task->id])
            ->assertGraphQLValidationKeys(['input.commit']);
        $this->assertStringContainsString('Ohne Commit', __('release.commit_format', [], 'de'));
        $this->assertStringContainsString('No commit', __('release.commit_format', [], 'en'));
    }

    public function test_the_value_class_leaves_other_text_as_typed_and_null_alone(): void
    {
        $this->assertNull(CommitValue::normalize(null));
        $this->assertSame('nichts', CommitValue::normalize(' nichts '));
        $this->assertSame('abc12', CommitValue::normalize('abc12'));
    }
}
