<?php

namespace Tests\Feature\GraphQL;

use App\Core\Activity\ActivityEntry;
use App\Core\Activity\ActivityTypes;
use App\Models\Comment;
use App\Models\Document;
use App\Models\Label;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\Todo;
use App\Planer\Export;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/** What the plan leaves in the activity log, through the real API (Auftrag 53 B, docs/protokoll.md §4 and §5). */
class PlanActivityTest extends GraphQLTestCase
{
    private int $from = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->as('owner');
        $this->startHere();
    }

    public function test_the_planner_registers_its_kinds(): void
    {
        $this->assertSame(['project', 'milestone', 'todo', 'task', 'comment', 'document', 'label'], $this->app->make(ActivityTypes::class)->keys());
    }

    public function test_new_elements_are_one_entry_each_without_values(): void
    {
        $label = Label::factory()->for($this->project)->create(['key' => 'backend']);
        $this->startHere();

        $this->change('mutation ($p: ID!) { createMilestone(input: {projectId: $p, title: "1.0"}) { id } }', ['p' => $this->project->id]);
        $this->change('mutation ($m: ID!) { createTodo(input: {milestoneId: $m, title: "Login"}) { id } }', ['m' => $this->milestone->id]);
        $this->change('mutation ($t: ID!, $u: ID!, $l: ID!) { createTask(input: {todoId: $t, title: "Form", assigneeId: $u, labelIds: [$l], commit: "abc1234"}) { id } }', ['t' => $this->todo->id, 'u' => $this->users['member']->id, 'l' => $label->id]);

        $this->assertSame([['milestone', 'created', '1.0', null], ['todo', 'created', 'Login', null], ['task', 'created', 'Form', null]], $this->log());
        $this->assertSame([[$this->project->id, $this->users['owner']->id, 'web']], $this->entries()->map(fn (ActivityEntry $entry): array => [$entry->project_id, $entry->actor_id, $entry->channel->value])->unique()->values()->all());
    }

    public function test_a_change_shows_old_and_new_and_notes_long_texts_only(): void
    {
        $this->task->update(['title' => 'Before']);
        $this->startHere();

        $this->change('mutation ($id: ID!, $d: RichText) { updateTask(id: $id, input: {title: "After", description: $d, dueDate: "2027-01-31", userStory: {role: "secret role", goal: "secret goal", benefit: "secret benefit"}}) { id } }', ['id' => $this->task->id, 'd' => $this->doc('secret text')]);

        $this->assertEquals([['task', 'updated', 'After', ['title' => ['Before', 'After'], 'description' => true, 'user_story' => true, 'due_date' => [null, '2027-01-31']]]], $this->log());
        $this->assertStringNotContainsString('secret', DB::table('activity_log')->get()->toJson());
    }

    public function test_project_milestone_and_todo_are_recorded(): void
    {
        $this->milestone->update(['title' => 'M']);
        $this->todo->update(['title' => 'T']);
        $this->startHere();

        $this->change('mutation ($id: ID!) { updateProject(id: $id, input: {name: "Planner"}) { id } }', ['id' => $this->project->id]);
        $this->change('mutation ($id: ID!) { updateMilestone(id: $id, input: {releaseVersion: "1.2", releaseStatus: PLANNED}) { id } }', ['id' => $this->milestone->id]);
        $this->change('mutation ($id: ID!) { updateTodo(id: $id, input: {title: "T2"}) { id } }', ['id' => $this->todo->id]);

        $this->assertEquals([
            ['project', 'updated', 'Planner', ['name' => ['Mollo Planer', 'Planner']]],
            ['milestone', 'updated', 'M', ['release_version' => [null, '1.2'], 'release_status' => [null, 'planned']]],
            ['todo', 'updated', 'T2', ['title' => ['T', 'T2']]],
        ], $this->log());
    }

    public function test_an_assignment_names_accounts_and_never_people(): void
    {
        $this->change('mutation ($id: ID!, $u: ID) { assignTask(id: $id, assigneeId: $u) { id } }', ['id' => $this->task->id, 'u' => $this->users['member']->id]);
        $this->change('mutation ($id: ID!, $u: ID) { assignTask(id: $id, assigneeId: $u) { id } }', ['id' => $this->task->id, 'u' => $this->users['member']->id]);

        $this->assertSame([['task', 'assigned', $this->task->title, ['assigned_user_id' => [null, ['user' => $this->users['member']->id]]]]], $this->log(), 'the same again changes nothing');
        $this->assertStringNotContainsString('David', DB::table('activity_log')->get()->toJson());
    }

    public function test_labels_and_commits_of_a_task(): void
    {
        [$a, $b] = [Label::factory()->for($this->project)->create(['key' => 'backend', 'position' => 0]), Label::factory()->for($this->project)->create(['key' => 'docs', 'position' => 1])];
        $this->startHere();
        $set = 'mutation ($t: ID!, $l: [ID!]!) { setTaskLabels(taskId: $t, labelIds: $l) { id } }';

        $this->change($set, ['t' => $this->task->id, 'l' => [$b->id]]);
        $this->change($set, ['t' => $this->task->id, 'l' => [$b->id, $a->id]]);
        $this->change($set, ['t' => $this->task->id, 'l' => [$a->id, $b->id]]);
        $this->change($set, ['t' => $this->task->id, 'l' => [$a->id]]);
        $this->assertSame([[null, 'docs'], ['docs', 'backend, docs'], ['backend, docs', 'backend']], array_map(fn (array $row): array => $row[3]['labels'], $this->log()));

        $this->startHere();
        $this->change('mutation ($id: ID!) { addTaskCommit(id: $id, sha: "abc1234") { id } }', ['id' => $this->task->id]);
        $this->change('mutation ($id: ID!) { addTaskCommit(id: $id, sha: "abc1234") { id } }', ['id' => $this->task->id]);
        $this->change('mutation ($id: ID!) { removeTaskCommit(id: $id, sha: "abc1234") { id } }', ['id' => $this->task->id]);
        Task::withoutEvents(fn () => $this->task->forceFill(['status' => 'done'])->save());
        $this->change('mutation ($id: ID!) { updateTask(id: $id, input: {commit: "none"}) { id } }', ['id' => $this->task->id]);
        $this->assertSame([[null, 'abc1234'], ['abc1234', null], [null, 'none']], array_map(fn (array $row): array => $row[3]['commits'], $this->log()));
    }

    public function test_the_labels_of_the_project(): void
    {
        Label::factory()->for($this->project)->create(['key' => 'old', 'names' => ['en' => 'Old']]);
        Label::factory()->for($this->project)->create(['key' => 'kept', 'names' => ['en' => 'Kept'], 'color' => 'red', 'category' => null, 'position' => 1]);
        $this->startHere();

        $this->change('mutation ($p: ID!) { updateProjectLabels(projectId: $p, labels: [{key: "kept", names: [{locale: EN, name: "Kept"}], color: BLUE}, {key: "new", names: [{locale: EN, name: "New"}], color: RED}]) { id } }', ['p' => $this->project->id]);

        $this->assertEquals([['label', 'deleted', 'old', null], ['label', 'updated', 'kept', ['color' => ['red', 'blue']]], ['label', 'created', 'new', null]], $this->log());
        $this->assertCount(1, $this->entries()->pluck('batch_id')->unique());
    }

    public function test_only_the_moved_element_is_recorded_not_its_siblings(): void
    {
        $tasks = [$this->task, ...Task::factory()->count(3)->for($this->todo)->sequence(fn ($s) => ['board_position' => $s->index + 1])->create()->all()];
        $this->startHere();

        $this->change('mutation ($id: ID!) { moveTaskInTodo(id: $id, position: 0) { id } }', ['id' => $tasks[3]->id]);
        $this->change('mutation ($id: ID!) { moveTaskInTodo(id: $id, position: 0) { id } }', ['id' => $tasks[3]->id]);
        $this->change('mutation ($id: ID!) { moveTask(id: $id, status: OPEN, position: 2) { id } }', ['id' => $tasks[0]->id]);

        $this->assertSame([
            ['task', 'moved', $tasks[3]->title, ['position' => [3, 0]]],
            ['task', 'moved', $tasks[0]->title, ['board_position' => [0, 2]]],
        ], $this->log());
    }

    public function test_a_move_to_another_parent_names_both(): void
    {
        $otherMilestone = Milestone::factory()->for($this->project)->create(['position' => 1]);
        $otherTodo = Todo::factory()->for($otherMilestone)->create();
        Todo::factory()->for($this->milestone)->create(['position' => 1]);
        $this->startHere();

        $this->change('mutation ($id: ID!, $t: ID!) { moveTaskToTodo(id: $id, todoId: $t) { id } }', ['id' => $this->task->id, 't' => $otherTodo->id]);
        $this->change('mutation ($id: ID!, $m: ID!) { moveTodo(id: $id, milestoneId: $m, position: 0) { id } }', ['id' => $this->todo->id, 'm' => $otherMilestone->id]);
        $this->change('mutation ($id: ID!) { moveMilestone(id: $id, position: 0) { id } }', ['id' => $otherMilestone->id]);

        $this->assertSame([
            ['task', 'moved', $this->task->title, ['todo_id' => [$this->todo->id, $otherTodo->id]]],
            ['todo', 'moved', $this->todo->title, ['milestone_id' => [$this->milestone->id, $otherMilestone->id]]],
            ['milestone', 'moved', $otherMilestone->title, ['position' => [1, 0]]],
        ], $this->log());
    }

    public function test_a_new_status_is_recorded_but_not_what_follows_from_it(): void
    {
        $this->change('mutation ($id: ID!) { moveTask(id: $id, status: DONE, position: 0) { id } }', ['id' => $this->task->id]);

        $this->assertSame('done', $this->milestone->fresh()?->status->value, 'todo and milestone followed');
        $this->assertSame([['task', 'updated', $this->task->title, ['status' => ['open', 'done']]]], $this->log());
    }

    public function test_sorting_a_whole_list_leaves_no_entry(): void
    {
        $other = Milestone::factory()->for($this->project)->create(['position' => 1]);
        $this->startHere();

        $this->change('mutation ($p: ID!, $ids: [ID!]!) { reorderSiblings(projectId: $p, level: MILESTONES, ids: $ids) { moveCount } }', ['p' => $this->project->id, 'ids' => [$other->id, $this->milestone->id]])->assertJsonPath('data.reorderSiblings.moveCount', 2);

        $this->assertSame([], $this->log());
    }

    public function test_a_comment_is_recorded_without_its_text(): void
    {
        $this->change('mutation ($t: ID!, $b: RichText!) { addComment(input: {taskId: $t, body: $b}) { id } }', ['t' => $this->task->id, 'b' => $this->doc('secret one')]);
        $id = Comment::query()->latest('id')->value('id');
        $this->change('mutation ($id: ID!, $b: RichText!) { updateComment(id: $id, input: {body: $b}) { id } }', ['id' => $id, 'b' => $this->doc('secret two')]);
        $this->change('mutation ($id: ID!) { deleteComment(id: $id) { id } }', ['id' => $id]);

        $title = $this->task->title;
        $this->assertSame([['comment', 'created', $title, null], ['comment', 'updated', $title, ['body' => true]], ['comment', 'deleted', $title, null]], $this->log());
        $this->assertSame([$this->project->id], $this->entries()->pluck('project_id')->unique()->all());
        $this->assertStringNotContainsString('secret', DB::table('activity_log')->get()->toJson());
    }

    public function test_a_document_is_recorded_without_its_content(): void
    {
        $this->change('mutation ($p: ID!, $c: RichText!) { createDocument(input: {projectId: $p, title: "Notes", contentJson: $c}) { id } }', ['p' => $this->project->id, 'c' => $this->doc('secret one')]);
        $id = Document::query()->latest('id')->value('id');
        $member = $this->users['member']->id;
        $share = 'mutation ($id: ID!, $s: [DocumentShareInput!]) { setDocumentSharing(id: $id, input: {projectAccess: NONE, shares: $s}) { id } }';

        $this->change('mutation ($id: ID!, $c: RichText!) { updateDocument(id: $id, revision: 1, input: {title: "Minutes", contentJson: $c}) { id } }', ['id' => $id, 'c' => $this->doc('secret two')]);
        $this->change($share, ['id' => $id, 's' => [['userId' => $member, 'access' => 'EDIT']]]);
        $this->change($share, ['id' => $id, 's' => [['userId' => $member, 'access' => 'EDIT']]]);
        $this->change('mutation ($id: ID!, $u: ID!) { transferDocument(id: $id, ownerId: $u) { id } }', ['id' => $id, 'u' => $member]);

        $this->assertEquals([
            ['document', 'created', 'Notes', null],
            ['document', 'updated', 'Minutes', ['title' => ['Notes', 'Minutes'], 'content' => true]],
            ['document', 'updated', 'Minutes', ['project_access' => ['read', 'none']]],
            ['document', 'updated', 'Minutes', ['shares' => true]],
            ['document', 'assigned', 'Minutes', ['owner_id' => [['user' => $this->users['owner']->id], ['user' => $member]]]],
        ], $this->log());
        $this->assertStringNotContainsString('secret', DB::table('activity_log')->get()->toJson());
    }

    public function test_the_trash_records_the_element_a_person_deleted_and_not_what_went_with_it(): void
    {
        Todo::factory()->for($this->milestone)->create(['position' => 1]);
        $this->startHere();

        $this->change('mutation ($id: ID!) { deleteMilestone(id: $id) { id } }', ['id' => $this->milestone->id]);
        $this->change('mutation ($id: ID!) { restoreFromTrash(deletionId: $id) { deletionId } }', ['id' => $this->milestone->fresh()?->deletion_id]);
        $this->change('mutation ($id: ID!) { deleteMilestone(id: $id) { id } }', ['id' => $this->milestone->id]);
        $this->change('mutation ($p: ID!) { emptyProjectTrash(projectId: $p) }', ['p' => $this->project->id]);

        $this->assertSame(['deleted', 'restored', 'deleted', 'purged'], array_column($this->log(), 1));
        $this->assertSame([['milestone', $this->milestone->title]], $this->entries()->map(fn (ActivityEntry $entry): array => [$entry->subject_type, $entry->subject_label])->unique()->values()->all());
    }

    public function test_archiving_and_bringing_back(): void
    {
        foreach (['archiveProject', 'archiveProject', 'unarchiveProject'] as $mutation) {
            $this->change("mutation (\$id: ID!) { {$mutation}(id: \$id) { id } }", ['id' => $this->project->id]);
        }

        $this->assertSame([['project', 'archived', 'Mollo Planer', null], ['project', 'unarchived', 'Mollo Planer', null]], $this->log());
    }

    public function test_a_private_idea_is_not_recorded(): void
    {
        $this->change('mutation { createIdea(input: {title: "Mine alone"}) { id } }');

        $this->assertSame([], $this->log());
    }

    public function test_a_refused_change_leaves_no_entry(): void
    {
        $this->as('stranger')->gql('mutation ($id: ID!) { updateTask(id: $id, input: {title: "No"}) { id } }', ['id' => $this->task->id])->assertJsonPath('data', null);

        $this->assertSame([], $this->log());
    }

    // ─── Import ─────────────────────────────────────────────────

    public function test_an_import_is_one_group_with_one_entry_per_element(): void
    {
        $gone = Task::factory()->for($this->todo)->create(['board_position' => 1]);
        Label::factory()->for($this->project)->create(['key' => 'backend']);
        $document = app(Export::class)->document($this->project->fresh() ?? $this->project);
        $tasks = &$document['milestones'][0]['todos'][0]['tasks'];
        $tasks = [['id' => 'k-new-1', 'title' => 'New one', 'status' => 'open', 'assigneeEmail' => $this->users['member']->email, 'labels' => ['backend']], $tasks[0]];
        $tasks[1]['title'] = 'Renamed';
        unset($tasks);
        $before = $this->task->title;
        $this->startHere();

        $this->import($document, dryRun: true);
        $this->assertSame([], $this->log(), 'a dry run leaves nothing');

        $this->import($document);
        $this->assertSame([
            ['task', 'created', 'New one', null],
            ['task', 'updated', 'Renamed', ['title' => [$before, 'Renamed']]],
            ['task', 'deleted', $gone->title, null],
        ], $this->log(), 'the new order of the others is no entry');
        $this->assertCount(1, $this->entries()->pluck('batch_id')->unique());
        $this->assertSame([$this->users['owner']->id], $this->entries()->pluck('actor_id')->unique()->all());
    }

    public function test_an_import_that_is_refused_or_changes_nothing_leaves_no_entry(): void
    {
        $document = app(Export::class)->document($this->project->fresh() ?? $this->project);
        $this->import($document);

        $document['milestones'][0]['title'] = 'Renamed';
        $document['milestones'][0]['todos'][0]['tasks'][0]['id'] = 'k-999999';
        $this->import($document, ok: false);

        $this->assertSame([], $this->log());
    }

    public function test_two_imports_in_one_request_are_two_groups(): void
    {
        $document = ['format' => 'planer-v2', 'revision' => 0, 'project' => ['name' => 'Twice', 'locale' => 'en', 'members' => []], 'milestones' => []];

        $this->as('admin')->change('mutation ($d: String!) { a: importPlan(document: $d) { ok } b: importPlan(document: $d) { ok } }', ['d' => json_encode($document)]);

        $this->assertSame([['project', 'created', 'Twice', null], ['project', 'created', 'Twice', null]], $this->log());
        $this->assertCount(2, $this->entries()->pluck('batch_id')->unique());
        $this->assertSame(2, Project::query()->where('name', 'Twice')->count());
    }

    public function test_a_task_moved_and_renamed_by_an_import_has_two_entries(): void
    {
        $other = Todo::factory()->for($this->milestone)->create(['position' => 1]);
        $before = $this->task->title;
        $this->startHere();

        $this->import(['format' => 'planer-v2', 'excerpt' => true, 'milestones' => [['id' => "m-{$this->milestone->id}", 'todos' => [['id' => "t-{$other->id}", 'tasks' => [['id' => "k-{$this->task->id}", 'title' => 'Renamed']]]]]]], 'PARTIAL');

        $this->assertEqualsCanonicalizing([
            ['task', 'updated', 'Renamed', ['title' => [$before, 'Renamed']]],
            ['task', 'moved', 'Renamed', ['todo_id' => [$this->todo->id, $other->id]]],
        ], $this->log());
    }

    // ─── Helpers ────────────────────────────────────────────────

    /** @param  array<string, mixed>  $variables */
    private function change(string $mutation, array $variables = []): TestResponse
    {
        return $this->gql($mutation, $variables)->assertGraphQLErrorFree();
    }

    /** @param  array<string, mixed>  $document */
    private function import(array $document, string $mode = 'FULL', bool $dryRun = false, bool $ok = true): void
    {
        $this->change('mutation ($p: ID, $d: String!, $m: ImportMode!, $dry: Boolean!) { importPlan(projectId: $p, document: $d, mode: $m, dryRun: $dry) { ok errors { path message } } }', [
            'p' => $this->project->id, 'd' => json_encode($document), 'm' => $mode, 'dry' => $dryRun,
        ])->assertJsonPath('data.importPlan.ok', $ok);
    }

    private function startHere(): void
    {
        $this->from = (int) ActivityEntry::query()->max('id');
    }

    /** @return Collection<int, ActivityEntry> */
    private function entries(): Collection
    {
        return ActivityEntry::query()->where('id', '>', $this->from)->orderBy('id')->get();
    }

    /** @return list<array{string, string, string|null, array<string, mixed>|null}> */
    private function log(): array
    {
        return $this->entries()->map(fn (ActivityEntry $entry): array => [$entry->subject_type, $entry->action->value, $entry->subject_label, $entry->changes])->values()->all();
    }
}
