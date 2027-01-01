<?php

namespace Tests\Feature\GraphQL;

use App\Models\Comment;
use App\Models\Document;
use App\Models\Task;
use App\Models\Template;
use App\Services\Deletion;
use Illuminate\Support\Facades\DB;
use Nuwave\Lighthouse\Schema\SchemaBuilder;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * The mutations an archived project refuses (rollen-funktionen-rechte.md
 * §7.7: archived means read only). Every mutation of the schema is either
 * one of the cases below or excluded with a reason, so a new mutation gets
 * a decision here. Each case is sent in an archived project by the owner
 * and by an admin (projects.manageAny), and must be refused with the
 * message for the archive.
 */
class ArchivedProjectMutationsTest extends GraphQLTestCase
{
    /** Not a write into one project, or allowed in the archive. */
    private const EXCLUDED = [
        'archiveProject' => 'allowed in the archive (project.archive)',
        'unarchiveProject' => 'brings the project back (project.archive)',
        'restoreFromTrash' => 'allowed in the archive (trash.restore, §7.7)',
        'approveUser' => 'user administration',
        'setProjectCreatorRole' => 'app settings, belong to no project',
        'createApiToken' => 'personal token',
        'createAgent' => 'user administration',
        'createAgentToken' => 'user administration',
        'revokeAgentToken' => 'user administration',
        'updateAgentProfile' => 'agents (agents.manage), belong to no project',
        'deactivateAgent' => 'agents (agents.manage), belong to no project',
        'reactivateAgent' => 'agents (agents.manage), belong to no project',
        'upsertAgentTemplate' => 'agents (agents.manage), belong to no project',
        'deleteAgentTemplate' => 'agents (agents.manage), belong to no project',
        'resetAgentTemplate' => 'agents (agents.manage), belong to no project',
        'updateAgentSharedRules' => 'agents (agents.manage), belong to no project',
        'setAgentProjects' => 'per project: an archived project is refused in the answer (code ARCHIVED, AgentsTest)',
        'createOAuthClient' => 'login service, belongs to no project',
        'createCustomer' => 'billing, belongs to no project',
        'updateCustomer' => 'billing, belongs to no project',
        'archiveCustomer' => 'billing, belongs to no project',
        'updateBillingSettings' => 'billing, belongs to no project',
        'createInvoiceDraft' => 'billing (billing.manage): a finished, archived project is still billed',
        'updateInvoiceDraft' => 'billing, belongs to no project',
        'deleteInvoiceDraft' => 'billing, belongs to no project',
        'issueInvoice' => 'billing, belongs to no project',
        'markInvoicePaid' => 'billing, belongs to no project',
        'cancelInvoice' => 'billing, belongs to no project',
        'exportInvoicePdf' => 'billing, reads a stored file',
        'previewInvoicePdf' => 'billing, reads a draft',
        'uploadLetterhead' => 'PDF frame, belongs to no project',
        'removeLetterhead' => 'PDF frame, belongs to no project',
        'updatePdfFrame' => 'PDF frame, belongs to no project',
        'sampleInvoicePdf' => 'PDF frame, belongs to no project',
        'setProjectShowPrices' => 'billing (billing.manage, not a project right): only the display of the prices, as with the customer',
        'setProjectCustomer' => 'billing (billing.manage, not a project right): a finished, archived project is still billed',
        'setMilestonePrice' => 'billing (billing.manage, not a project right): a finished, archived project is still billed',
        'revokeOAuthClient' => 'login service, belongs to no project',
        'createTemplate' => 'templates belong to no project',
        'uploadProjectAiContextFile' => 'multipart request; refused by the same policy, tested in AiContextTest',
        'exportDocumentPdf' => 'reads the document (export is reading, allowed in the archive)',
        'createIdea' => 'ideas belong to a person, not to a project',
        'updateIdea' => 'ideas belong to a person, not to a project',
        'setIdeaStatus' => 'ideas belong to a person, not to a project',
        'deleteIdea' => 'ideas belong to a person, not to a project',
        'adoptIdea' => 'a proposal into an archived project is refused by its own check (IdeaProposalTest), a new project is no archived one',
        'discardIdea' => 'ideas belong to a person, not to a project',
        'createTemplateFromFile' => 'templates belong to no project',
        'createTemplateFromProject' => 'reads the project (planer.export holds in the archive), writes a template',
        'createProject' => 'a new project is not archived',
        'createRole' => 'roles and functions belong to no project',
        'createRoleFunction' => 'roles and functions belong to no project',
        'createUser' => 'user administration',
        'deleteApiToken' => 'personal token',
        'deleteTemplate' => 'templates belong to no project',
        'deleteRole' => 'roles and functions belong to no project',
        'deleteRoleFunction' => 'roles and functions belong to no project',
        'deleteUser' => 'user administration',
        'deleteUserAvatar' => 'user profile',
        'draftPlan' => 'writes nothing',
        'duplicateTemplate' => 'templates belong to no project',
        'duplicateRole' => 'roles and functions belong to no project',
        'duplicateRoleFunction' => 'roles and functions belong to no project',
        'rejectUser' => 'user administration',
        'resetRole' => 'roles and functions belong to no project',
        'resetRoleFunction' => 'roles and functions belong to no project',
        'resetUserTwoFactor' => 'user administration',
        'setDefaultRole' => 'roles and functions belong to no project',
        'updateAppSettings' => 'application settings',
        'updateTemplate' => 'templates belong to no project',
        'updateMyAvatar' => 'user profile',
        'updateMyNotifications' => 'user profile',
        'createProjectFolder' => 'personal folders, change no project',
        'saveProjectFolders' => 'personal folders, change no project',
        'deleteProjectFolder' => 'personal folders, change no project',
        'assignProjectToFolder' => 'personal folders, change no project',
        'updateRole' => 'roles and functions belong to no project',
        'updateRoleFunction' => 'roles and functions belong to no project',
        'updateUser' => 'user administration',
    ];

    /** Tables a refused mutation must leave unchanged. */
    private const TABLES = ['projects', 'project_user', 'milestones', 'todos', 'tasks', 'comments', 'label_task', 'documents', 'document_shares', 'document_versions'];

    private Comment $comment;

    private Document $document;

    /** A task in the trash, deleted before the project was archived. */
    private string $deletionId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->document = Document::factory()->for($this->project)->create(['owner_id' => $this->users['owner']->id, 'project_access' => 'edit']);
        $this->comment = Comment::factory()->for($this->task)->for($this->users['owner'], 'author')->create();
        $this->deletionId = (string) app(Deletion::class)->delete(Task::factory()->for($this->todo)->create())->deletion_id;
        $this->project->forceFill(['archived_at' => now()])->save();
    }

    /**
     * @param  \Closure(self): array<string, mixed>  $variables
     */
    #[DataProvider('refusedWhenArchived')]
    public function test_the_owner_cannot_write_into_an_archived_project(string $mutation, \Closure $variables): void
    {
        $this->assertRefused('owner', $mutation, $variables);
    }

    /**
     * @param  \Closure(self): array<string, mixed>  $variables
     */
    #[DataProvider('refusedWhenArchived')]
    public function test_an_admin_cannot_write_into_an_archived_project_either(string $mutation, \Closure $variables): void
    {
        // Only the author edits a comment, archived or not.
        $message = $this->dataName() === 'updateComment' ? 'Dafür fehlt dir die Berechtigung.' : null;

        $this->assertRefused('admin', $mutation, $variables, $message);
    }

    /**
     * One case per mutation, keyed by its name, written as the owner (who is
     * also the author of the comment) would send it in an active project.
     *
     * @return array<string, array{string, \Closure(self): array<string, mixed>}>
     */
    public static function refusedWhenArchived(): array
    {
        $project = fn (self $test) => ['id' => $test->project->id];
        $milestone = fn (self $test) => ['id' => $test->milestone->id];
        $todo = fn (self $test) => ['id' => $test->todo->id];
        $task = fn (self $test) => ['id' => $test->task->id];

        return [
            'addComment' => ['mutation ($t: ID!, $b: RichText!) { addComment(input: {taskId: $t, body: $b}) { id } }', fn (self $test) => ['t' => $test->task->id, 'b' => $test->doc('Neu')]],
            'assignTask' => ['mutation ($id: ID!, $u: ID!) { assignTask(id: $id, assigneeId: $u) { id } }', fn (self $test) => ['id' => $test->task->id, 'u' => $test->users['member']->id]],
            'createMilestone' => ['mutation ($p: ID!) { createMilestone(input: {projectId: $p, title: "Neu"}) { id } }', fn (self $test) => ['p' => $test->project->id]],
            'createTask' => ['mutation ($t: ID!) { createTask(input: {todoId: $t, title: "Neu"}) { id } }', fn (self $test) => ['t' => $test->todo->id]],
            'createTodo' => ['mutation ($m: ID!) { createTodo(input: {milestoneId: $m, title: "Neu"}) { id } }', fn (self $test) => ['m' => $test->milestone->id]],
            'deleteComment' => ['mutation ($id: ID!) { deleteComment(id: $id) { id } }', fn (self $test) => ['id' => $test->comment->id]],
            'createDocument' => ['mutation ($p: ID!, $c: RichText!) { createDocument(input: {projectId: $p, title: "Neu", contentJson: $c}) { id } }', fn (self $test) => ['p' => $test->project->id, 'c' => $test->doc('Neu')]],
            'updateDocument' => ['mutation ($id: ID!) { updateDocument(id: $id, revision: 1, input: {title: "Neu"}) { id } }', fn (self $test) => ['id' => $test->document->id]],
            'setDocumentSharing' => ['mutation ($id: ID!) { setDocumentSharing(id: $id, input: {projectAccess: EDIT}) { id } }', fn (self $test) => ['id' => $test->document->id]],
            'restoreDocumentVersion' => ['mutation ($id: ID!) { restoreDocumentVersion(id: $id, revision: 1) { id } }', fn (self $test) => ['id' => $test->document->id]],
            'transferDocument' => ['mutation ($id: ID!, $u: ID!) { transferDocument(id: $id, ownerId: $u) { id } }', fn (self $test) => ['id' => $test->document->id, 'u' => $test->users['member']->id]],
            'deleteDocument' => ['mutation ($id: ID!) { deleteDocument(id: $id) { id } }', fn (self $test) => ['id' => $test->document->id]],
            'deleteMilestone' => ['mutation ($id: ID!) { deleteMilestone(id: $id) { id } }', $milestone],
            'deleteProject' => ['mutation ($id: ID!) { deleteProject(id: $id) { id } }', $project],
            'deleteTask' => ['mutation ($id: ID!) { deleteTask(id: $id) { id } }', $task],
            'emptyProjectTrash' => ['mutation ($p: ID!) { emptyProjectTrash(projectId: $p) }', fn (self $test) => ['p' => $test->project->id]],
            'purgeFromTrash' => ['mutation ($id: ID!) { purgeFromTrash(deletionId: $id) }', fn (self $test) => ['id' => $test->deletionId]],
            'deleteTodo' => ['mutation ($id: ID!) { deleteTodo(id: $id) { id } }', $todo],
            'moveMilestone' => ['mutation ($id: ID!) { moveMilestone(id: $id, position: 0) { id } }', $milestone],
            'sortMilestones' => ['mutation ($p: ID!) { sortMilestones(projectId: $p) { revision } }', fn (self $test) => ['p' => $test->project->id]],
            'reorderSiblings' => ['mutation ($p: ID!) { reorderSiblings(projectId: $p, level: MILESTONES, ids: []) { revision } }', fn (self $test) => ['p' => $test->project->id]],
            'moveTask' => ['mutation ($id: ID!) { moveTask(id: $id, status: DONE, position: 0) { id } }', $task],
            'setProjectWebhook' => ['mutation ($p: ID!) { setProjectWebhook(projectId: $p, input: {kind: GITHUB, target: "a/b", secret: "x"}) { id } }', fn (self $test) => ['p' => $test->project->id]],
            'removeProjectWebhook' => ['mutation ($p: ID!) { removeProjectWebhook(projectId: $p) { id } }', fn (self $test) => ['p' => $test->project->id]],
            'testProjectWebhook' => ['mutation ($p: ID!) { testProjectWebhook(projectId: $p) { ok } }', fn (self $test) => ['p' => $test->project->id]],
            'setProjectAiContext' => ['mutation ($p: ID!) { setProjectAiContext(projectId: $p, input: {text: "x"}) { id } }', fn (self $test) => ['p' => $test->project->id]],
            'removeProjectAiContextFile' => ['mutation ($p: ID!) { removeProjectAiContextFile(projectId: $p) { id } }', fn (self $test) => ['p' => $test->project->id]],
            'clearProjectAiContext' => ['mutation ($p: ID!) { clearProjectAiContext(projectId: $p) { id } }', fn (self $test) => ['p' => $test->project->id]],
            'importPlan' => ['mutation ($p: ID!, $d: String!) { importPlan(projectId: $p, document: $d) { ok } }', fn (self $test) => ['p' => $test->project->id, 'd' => '{}']],
            'moveTaskInTodo' => ['mutation ($id: ID!) { moveTaskInTodo(id: $id, position: 0) { id } }', $task],
            'moveTaskToTodo' => ['mutation ($id: ID!, $t: ID!) { moveTaskToTodo(id: $id, todoId: $t) { id } }', fn (self $test) => ['id' => $test->task->id, 't' => $test->todo->id]],
            'moveTodo' => ['mutation ($id: ID!, $m: ID!) { moveTodo(id: $id, milestoneId: $m, position: 0) { id } }', fn (self $test) => ['id' => $test->todo->id, 'm' => $test->milestone->id]],
            'removeProjectMember' => ['mutation ($p: ID!, $u: ID!) { removeProjectMember(projectId: $p, userId: $u) { id } }', fn (self $test) => ['p' => $test->project->id, 'u' => $test->users['member']->id]],
            'updateProjectLabels' => ['mutation ($p: ID!) { updateProjectLabels(projectId: $p, labels: []) { id } }', fn (self $test) => ['p' => $test->project->id]],
            'applyTemplateLabels' => ['mutation ($p: ID!, $t: ID!) { applyTemplateLabels(projectId: $p, templateId: $t, mode: APPEND) { id } }', fn (self $test) => ['p' => $test->project->id, 't' => Template::factory()->create()->id]],
            'setProjectMember' => ['mutation ($p: ID!, $u: ID!) { setProjectMember(projectId: $p, userId: $u, role: "member") { id } }', fn (self $test) => ['p' => $test->project->id, 'u' => $test->users['stranger']->id]],
            'setTaskLabels' => ['mutation ($t: ID!) { setTaskLabels(taskId: $t, labelIds: []) { id } }', fn (self $test) => ['t' => $test->task->id]],
            'addTaskCommit' => ['mutation ($t: ID!) { addTaskCommit(id: $t, sha: "abc1234") { id } }', fn (self $test) => ['t' => $test->task->id]],
            'removeTaskCommit' => ['mutation ($t: ID!) { removeTaskCommit(id: $t, sha: "abc1234") { id } }', fn (self $test) => ['t' => $test->task->id]],
            'updateComment' => ['mutation ($id: ID!, $b: RichText!) { updateComment(id: $id, input: {body: $b}) { id } }', fn (self $test) => ['id' => $test->comment->id, 'b' => $test->doc('Neu')]],
            'updateMilestone' => ['mutation ($id: ID!) { updateMilestone(id: $id, input: {title: "Neu"}) { id } }', $milestone],
            'updateProject' => ['mutation ($id: ID!) { updateProject(id: $id, input: {name: "Neu"}) { id } }', $project],
            'updateTask' => ['mutation ($id: ID!) { updateTask(id: $id, input: {title: "Neu"}) { id } }', $task],
            'updateTodo' => ['mutation ($id: ID!) { updateTodo(id: $id, input: {title: "Neu"}) { id } }', $todo],
        ];
    }

    public function test_every_schema_mutation_is_either_refused_when_archived_or_excluded(): void
    {
        $unclassified = array_values(array_diff($this->schemaMutations(), array_keys(self::refusedWhenArchived()), array_keys(self::EXCLUDED)));
        sort($unclassified);

        $this->assertSame([], $unclassified, 'Mutations without an archive decision: '.implode(', ', $unclassified));
    }

    public function test_the_lists_name_only_mutations_of_the_schema(): void
    {
        $unknown = array_values(array_diff([...array_keys(self::refusedWhenArchived()), ...array_keys(self::EXCLUDED)], $this->schemaMutations()));

        $this->assertSame([], $unknown, 'Listed mutations the schema does not have: '.implode(', ', $unknown));
    }

    public function test_a_mutation_is_never_on_both_lists(): void
    {
        $this->assertSame([], array_values(array_intersect(array_keys(self::refusedWhenArchived()), array_keys(self::EXCLUDED))));
    }

    public function test_each_case_sends_the_mutation_it_is_named_after(): void
    {
        foreach (self::refusedWhenArchived() as $name => [$mutation]) {
            preg_match('/mutation\b[^{]*\{\s*(\w+)/', $mutation, $match);
            $this->assertSame($name, $match[1] ?? null);
        }
    }

    /**
     * @param  \Closure(self): array<string, mixed>  $variables
     */
    private function assertRefused(string $actor, string $mutation, \Closure $variables, ?string $message = null): void
    {
        $before = $this->snapshot();

        $this->as($actor)->withHeader('Accept-Language', 'de')->gql($mutation, $variables($this))
            ->assertGraphQLErrorMessage($message ?? trans('projects.archived', [], 'de'));

        $this->assertEquals($before, $this->snapshot());
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    private function snapshot(): array
    {
        return collect(self::TABLES)
            ->mapWithKeys(fn (string $table) => [$table => DB::table($table)->get()->map(fn (object $row) => (array) $row)->all()])
            ->all();
    }

    /**
     * @return list<string>
     */
    private function schemaMutations(): array
    {
        return $this->app->make(SchemaBuilder::class)->schema()->getMutationType()->getFieldNames();
    }
}
