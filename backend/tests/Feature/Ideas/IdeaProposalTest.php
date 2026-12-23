<?php

namespace Tests\Feature\Ideas;

use App\Enums\IdeaKind;
use App\Enums\IdeaState;
use App\Enums\ProjectRole;
use App\Mcp\Servers\MolloPlanerServer;
use App\Models\Idea;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Role;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Tests\Feature\GraphQL\GraphQLTestCase;
use Tests\McpTools;

/**
 * Ideas as proposals (Auftrag 83): addressed to a person who adopts or discards them. Agents create no projects; they
 * propose them, the person who adopts becomes owner and the agent a member with the role Agent.
 */
class IdeaProposalTest extends GraphQLTestCase
{
    private const CREATE = 'mutation ($in: CreateIdeaInput!) { createIdea(input: $in) { id kind addressedTo { id } viewerCanAdopt viewerCanDiscard } }';

    private const ADOPT = 'mutation ($id: ID!, $name: String, $dry: Boolean) { adoptIdea(id: $id, projectName: $name, dryRun: $dry) { ok dryRun projectId errors { message } changes { kind } } }';

    private const ADOPT_INTO = 'mutation ($id: ID!, $project: ID, $dry: Boolean) { adoptIdea(id: $id, projectId: $project, dryRun: $dry) { ok projectId errors { path message } } }';

    private const DISCARD = 'mutation ($id: ID!, $reason: String) { discardIdea(id: $id, reason: $reason) { status discardReason discardedBy { id } } }';

    private const READ = 'query ($id: ID!) { idea(id: $id) { title status kind viewerCanAdopt viewerCanDiscard viewerCanUpdate isDraftValid draftProblems adoptedProject { id } adoptedBy { id } } }';

    private User $agent;

    protected function setUp(): void
    {
        parent::setUp();

        $this->agent = User::factory()->agent()->create(['name' => 'Ada']);
    }

    /** A new project with one milestone and one todo. */
    private function projectDraft(string $name = 'Archiv'): string
    {
        return json_encode([
            'format' => 'planer-v2', 'revision' => 0, 'excerpt' => true,
            'project' => ['name' => $name, 'locale' => 'de', 'members' => []],
            'milestones' => [['id' => 'm-new-1', 'title' => 'Start', 'todos' => [['id' => 't-new-1', 'title' => 'Arbeit', 'tasks' => [['id' => 'k-new-1', 'title' => 'Erste Aufgabe', 'status' => 'open']]]]]],
        ], JSON_THROW_ON_ERROR);
    }

    /** One new todo in the existing milestone of the project. */
    private function planDraft(?Milestone $milestone = null): string
    {
        $milestone ??= $this->milestone;

        return json_encode([
            'format' => 'planer-v2', 'revision' => 0, 'excerpt' => true,
            'project' => ['name' => 'Irgendein Name', 'locale' => 'de', 'members' => []],
            'milestones' => [['id' => 'm-'.$milestone->id, 'title' => $milestone->title, 'todos' => [['id' => 't-new-1', 'title' => 'Ergänzung', 'tasks' => []]]]],
        ], JSON_THROW_ON_ERROR);
    }

    private function proposal(User $author, string $to, IdeaKind $kind = IdeaKind::PROJECT, array $attributes = []): Idea
    {
        return Idea::factory()->create([
            'user_id' => $author->id,
            'addressed_to_user_id' => $this->users[$to]->id,
            'kind' => $kind,
            'project_id' => $kind === IdeaKind::PLAN ? $this->project->id : null,
            'draft' => $kind === IdeaKind::PLAN ? $this->planDraft() : $this->projectDraft(),
            ...$attributes,
        ]);
    }

    // ─── Creating ────────────────────────────────────────────────────

    public function test_a_proposal_goes_to_a_person_who_may_create_projects_and_is_checked_by_a_dry_run(): void
    {
        $projects = Project::query()->count();

        $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Archiv', 'draft' => $this->projectDraft(), 'addressedToEmail' => $this->users['projektleitung']->email, 'kind' => 'PROJECT']])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.createIdea.kind', 'PROJECT')
            ->assertJsonPath('data.createIdea.addressedTo.id', (string) $this->users['projektleitung']->id)
            ->assertJsonPath('data.createIdea.viewerCanAdopt', false)
            ->assertJsonPath('data.createIdea.viewerCanDiscard', true);

        $this->assertSame($projects, Project::query()->count(), 'the dry run leaves nothing');
    }

    public function test_the_recipient_must_be_a_person_with_the_right(): void
    {
        $create = fn (array $in) => $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Vorschlag', 'draft' => $this->projectDraft(), ...$in]]);

        // An agent, nobody, oneself, a person without projects.create.
        $create(['addressedToEmail' => $this->agent->email, 'kind' => 'PROJECT'])->assertGraphQLValidationKeys(['input.addressedToEmail']);
        $create(['addressedToEmail' => 'niemand@example.ch', 'kind' => 'PROJECT'])->assertGraphQLValidationKeys(['input.addressedToEmail']);
        $create(['addressedToEmail' => $this->users['member']->email, 'kind' => 'PROJECT'])->assertGraphQLValidationKeys(['input.addressedToEmail']);
        $create(['addressedToEmail' => $this->users['stranger']->email, 'kind' => 'PROJECT'])->assertGraphQLValidationKeys(['input.addressedToEmail']);

        // A kind needs a recipient, a recipient a kind, a plan its project and planer.import there.
        $create(['kind' => 'PROJECT'])->assertGraphQLValidationKeys(['input.kind']);
        $create(['addressedToEmail' => $this->users['admin']->email])->assertGraphQLValidationKeys(['input.kind']);
        $create(['addressedToEmail' => $this->users['owner']->email, 'kind' => 'PLAN', 'draft' => $this->planDraft()])->assertGraphQLValidationKeys(['input.projectId']);
        $this->as('owner')->gql(self::CREATE, ['in' => ['title' => 'Ergänzung', 'draft' => $this->planDraft(), 'projectId' => $this->project->id, 'addressedToEmail' => $this->users['member']->email, 'kind' => 'PLAN']])
            ->assertGraphQLValidationKeys(['input.addressedToEmail']);

        $this->assertSame(0, Idea::query()->count());
    }

    public function test_a_plan_goes_to_someone_with_planer_import_in_the_project(): void
    {
        $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Ergänzung', 'draft' => $this->planDraft(), 'projectId' => $this->project->id, 'addressedToEmail' => $this->users['manager']->email, 'kind' => 'PLAN']])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.createIdea.kind', 'PLAN');
    }

    public function test_a_draft_that_would_not_go_in_keeps_the_proposal_from_being_made(): void
    {
        $other = Milestone::factory()->create(); // a milestone of another project

        $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Ergänzung', 'draft' => $this->planDraft($other), 'projectId' => $this->project->id, 'addressedToEmail' => $this->users['manager']->email, 'kind' => 'PLAN']])
            ->assertGraphQLValidationKeys(['input.draft']);

        $this->assertSame(0, Idea::query()->count());
    }

    public function test_an_author_has_at_most_ten_open_proposals(): void
    {
        foreach (range(1, 10) as $number) {
            $this->proposal($this->users['member'], 'projektleitung', attributes: ['title' => "Vorschlag {$number}"]);
        }

        // A discarded one and a private idea do not count; the eleventh open one is refused.
        $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Privat']])->assertJsonMissingPath('errors');
        $response = $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Elfter', 'draft' => $this->projectDraft(), 'addressedToEmail' => $this->users['admin']->email, 'kind' => 'PROJECT']]);
        $response->assertGraphQLValidationKeys(['input.addressedToEmail']);
        $this->assertStringContainsString('10', json_encode($response->json('errors'), JSON_UNESCAPED_UNICODE));

        Idea::query()->where('title', 'Vorschlag 1')->update(['status' => IdeaState::DISCARDED->value]);
        $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Jetzt geht es', 'draft' => $this->projectDraft(), 'addressedToEmail' => $this->users['admin']->email, 'kind' => 'PROJECT']])->assertJsonMissingPath('errors');
    }

    // ─── Seeing ──────────────────────────────────────────────────────

    public function test_author_recipient_and_view_any_see_a_proposal_others_do_not(): void
    {
        $idea = $this->proposal($this->users['member'], 'projektleitung', attributes: ['title' => 'Für Paula']);
        $list = 'query ($forMe: Boolean) { ideas(forMe: $forMe, first: 20) { data { title } } }';

        $this->as('projektleitung')->gql($list, ['forMe' => true])->assertJsonPath('data.ideas.data.0.title', 'Für Paula');
        $this->as('member')->gql($list)->assertJsonPath('data.ideas.data.0.title', 'Für Paula');
        $this->as('member')->gql($list, ['forMe' => true])->assertJsonCount(0, 'data.ideas.data');
        $this->as('admin')->gql(self::READ, ['id' => $idea->id])->assertJsonPath('data.idea.title', 'Für Paula')->assertJsonPath('data.idea.viewerCanAdopt', false);
        $this->as('manager')->gql(self::READ, ['id' => $idea->id])->assertJsonPath('data.idea', null);
        $this->as('manager')->gql($list)->assertJsonCount(0, 'data.ideas.data');

        $this->as('projektleitung')->gql(self::READ, ['id' => $idea->id])
            ->assertJsonPath('data.idea.viewerCanAdopt', true)
            ->assertJsonPath('data.idea.viewerCanUpdate', true) // the person it is addressed to may change it (Auftrag 90)
            ->assertJsonPath('data.idea.isDraftValid', true)
            ->assertJsonPath('data.idea.draftProblems', []);
    }

    public function test_the_viewer_counts_the_open_proposals_for_them(): void
    {
        $this->proposal($this->agent, 'projektleitung');
        $this->proposal($this->users['member'], 'projektleitung');
        $this->proposal($this->agent, 'projektleitung', attributes: ['status' => IdeaState::DISCARDED]);

        $this->as('projektleitung')->gql('{ me { openProposalsForMe } }')->assertJsonPath('data.me.openProposalsForMe', 2);
        $this->as('admin')->gql('{ me { openProposalsForMe } }')->assertJsonPath('data.me.openProposalsForMe', 0);
    }

    // ─── Adopting ────────────────────────────────────────────────────

    public function test_adopting_makes_the_recipient_owner_and_the_agent_a_member_with_the_role_agent(): void
    {
        Notification::fake();
        $idea = $this->proposal($this->agent, 'projektleitung');

        $preview = $this->as('projektleitung')->gql(self::ADOPT, ['id' => $idea->id, 'dry' => true])->assertJsonPath('data.adoptIdea.ok', true)->assertJsonPath('data.adoptIdea.projectId', null);
        $this->assertNotEmpty($preview->json('data.adoptIdea.changes'));
        $this->assertSame(IdeaState::OPEN, $idea->fresh()->status);

        $projectId = $this->as('projektleitung')->gql(self::ADOPT, ['id' => $idea->id, 'name' => 'Mollo-Archiv'])
            ->assertJsonPath('data.adoptIdea.ok', true)
            ->json('data.adoptIdea.projectId');

        $project = Project::query()->findOrFail($projectId);
        $this->assertSame('Mollo-Archiv', $project->name);
        $this->assertSame(ProjectRole::OWNER->value, $project->roleOf($this->users['projektleitung'])?->key);
        $this->assertSame(ProjectRole::AGENT->value, $project->roleOf($this->agent)?->key);
        $this->assertSame(1, $project->milestones()->count());

        $idea->refresh();
        $this->assertSame(IdeaState::ADOPTED, $idea->status);
        $this->assertSame((int) $projectId, (int) $idea->adopted_project_id);
        $this->assertSame($this->users['projektleitung']->id, $idea->adopted_by_user_id);

        // Afterwards it no longer changes: not by the agent, not adopted twice, not discarded.
        $this->assertFalse(Gate::forUser($this->agent)->allows('update', $idea));
        $this->assertFalse(Gate::forUser($this->agent)->allows('delete', $idea));
        $this->assertUnauthorized($this->as('projektleitung')->gql(self::ADOPT, ['id' => $idea->id]));
        $this->assertUnauthorized($this->as('projektleitung')->gql(self::DISCARD, ['id' => $idea->id]));
        $this->as('projektleitung')->gql(self::READ, ['id' => $idea->id])
            ->assertJsonPath('data.idea.adoptedProject.id', (string) $projectId)
            ->assertJsonPath('data.idea.isDraftValid', null);

        Notification::assertNothingSent();
    }

    public function test_only_the_recipient_adopts(): void
    {
        $idea = $this->proposal($this->users['member'], 'projektleitung');
        $projects = Project::query()->count();

        $this->assertUnauthorized($this->as('member')->gql(self::ADOPT, ['id' => $idea->id]));
        $this->assertUnauthorized($this->as('admin')->gql(self::ADOPT, ['id' => $idea->id]));
        $this->assertFalse(Gate::forUser($this->agent)->allows('adopt', $idea));

        // Nor through the import with ideaId, nor by setting the status.
        $import = 'mutation ($doc: String!, $idea: ID) { importPlan(document: $doc, mode: PARTIAL, appendOnly: true, ideaId: $idea) { ok errors { message } } }';
        $this->as('admin')->gql($import, ['doc' => $this->projectDraft(), 'idea' => $idea->id])->assertJsonPath('data.importPlan.ok', false);
        $this->assertUnauthorized($this->as('member')->gql('mutation ($id: ID!) { setIdeaStatus(id: $id, status: ADOPTED) { id } }', ['id' => $idea->id]));

        $this->assertSame($projects, Project::query()->count());
        $this->assertSame(IdeaState::OPEN, $idea->fresh()->status);
    }

    public function test_the_assistant_way_adopts_too_for_the_recipient(): void
    {
        $idea = $this->proposal($this->agent, 'projektleitung');

        $this->as('projektleitung')->gql('mutation ($id: ID) { draftPlan(messages: [{role: USER, content: "Hallo"}], ideaId: $id) { message } }', ['id' => $idea->id])
            ->assertJsonMissingPath('errors.0.extensions.validation.ideaId');

        $import = 'mutation ($doc: String!, $idea: ID) { importPlan(document: $doc, mode: PARTIAL, appendOnly: true, ideaId: $idea) { ok projectId } }';
        $projectId = $this->as('projektleitung')->gql($import, ['doc' => $this->projectDraft('Angepasst'), 'idea' => $idea->id])->assertJsonPath('data.importPlan.ok', true)->json('data.importPlan.projectId');

        $this->assertSame(IdeaState::ADOPTED, $idea->fresh()->status);
        $this->assertSame(ProjectRole::AGENT->value, Project::query()->findOrFail($projectId)->roleOf($this->agent)?->key);

        // A plan proposal goes only into its own project.
        $plan = $this->proposal($this->agent, 'owner', IdeaKind::PLAN);
        $elsewhere = Project::factory()->withMember($this->users['owner'], ProjectRole::OWNER)->create();
        $into = 'mutation ($project: ID, $doc: String!, $idea: ID) { importPlan(projectId: $project, document: $doc, mode: PARTIAL, appendOnly: true, ideaId: $idea) { ok errors { message } } }';
        $this->as('owner')->gql($into, ['project' => $elsewhere->id, 'doc' => $this->planDraft(), 'idea' => $plan->id])
            ->assertJsonPath('data.importPlan.ok', false)
            ->assertJsonPath('data.importPlan.errors.0.message', __('planer.import.idea_target_plan', ['project' => 'Mollo Planer']));
        $this->assertSame(IdeaState::OPEN, $plan->fresh()->status);
    }

    public function test_a_plan_is_added_to_the_project_of_the_idea(): void
    {
        $idea = $this->proposal($this->agent, 'manager', IdeaKind::PLAN);
        $todos = $this->milestone->todos()->count();

        $this->as('manager')->gql(self::ADOPT, ['id' => $idea->id])
            ->assertJsonPath('data.adoptIdea.ok', true)
            ->assertJsonPath('data.adoptIdea.projectId', (string) $this->project->id);

        $this->assertSame($todos + 1, $this->milestone->todos()->count());
        $this->assertSame($idea->id, $this->milestone->todos()->where('title', 'Ergänzung')->sole()->idea_id);
        $this->assertSame((int) $this->project->id, (int) $idea->fresh()->adopted_project_id);
    }

    /**
     * Auftrag 121 I-1: the person a proposal for a new project goes to may put it into an existing project instead, in
     * the dialog (adoptIdea with projectId), in the assistant (importPlan with projectId) and over MCP (import_plan).
     */
    public function test_a_proposal_for_a_new_project_goes_into_an_existing_project_when_the_recipient_chooses_it(): void
    {
        $idea = $this->proposal($this->agent, 'owner');
        $projects = Project::query()->count();
        $milestones = $this->project->milestones()->count();

        $this->as('owner')->gql(self::ADOPT_INTO, ['id' => $idea->id, 'project' => $this->project->id, 'dry' => true])
            ->assertJsonPath('data.adoptIdea.ok', true);
        $this->assertSame(IdeaState::OPEN, $idea->fresh()->status);

        $this->as('owner')->gql(self::ADOPT_INTO, ['id' => $idea->id, 'project' => $this->project->id])
            ->assertJsonPath('data.adoptIdea.ok', true)
            ->assertJsonPath('data.adoptIdea.projectId', (string) $this->project->id);

        $this->assertSame($projects, Project::query()->count());
        $this->assertSame($milestones + 1, $this->project->milestones()->count());
        $this->assertSame($idea->id, Todo::query()->where('title', 'Arbeit')->sole()->idea_id);

        $idea->refresh();
        $this->assertSame(IdeaState::ADOPTED, $idea->status);
        $this->assertSame((int) $this->project->id, (int) $idea->adopted_project_id);
        $this->assertSame((int) $this->project->id, (int) $idea->project_id);
        $this->assertNull($this->project->roleOf($this->agent), 'Joining an existing project is not part of adopting.');

        // The assistant's way.
        $assistant = $this->proposal($this->agent, 'owner');
        $import = 'mutation ($project: ID, $doc: String!, $idea: ID) { importPlan(projectId: $project, document: $doc, mode: PARTIAL, appendOnly: true, ideaId: $idea) { ok errors { path message } } }';
        $draft = json_decode($this->projectDraft(), true, 512, JSON_THROW_ON_ERROR);
        unset($draft['project']);
        $this->as('owner')->gql($import, ['project' => $this->project->id, 'doc' => json_encode($draft, JSON_THROW_ON_ERROR), 'idea' => $assistant->id])
            ->assertJsonPath('data.importPlan.ok', true);
        $this->assertSame((int) $this->project->id, (int) $assistant->fresh()->adopted_project_id);

        // Over MCP.
        $mcp = $this->proposal($this->agent, 'owner');
        MolloPlanerServer::actingAs($this->users['owner'])->tool(McpTools::of('import_plan'), [
            'project_id' => (string) $this->project->id, 'plan' => $draft, 'mode' => 'partial', 'append_only' => true, 'idea_id' => (string) $mcp->id,
        ])->assertOk()->assertHasNoErrors();
        $this->assertSame(IdeaState::ADOPTED, $mcp->fresh()->status);
        $this->assertSame((int) $this->project->id, (int) $mcp->fresh()->adopted_project_id);
    }

    public function test_a_proposal_goes_only_into_a_project_where_the_recipient_may_import(): void
    {
        $idea = $this->proposal($this->agent, 'projektleitung');
        $milestones = $this->project->milestones()->count();

        // Not visible to the recipient: refused as unknown.
        $this->assertUnauthorized($this->as('projektleitung')->gql(self::ADOPT_INTO, ['id' => $idea->id, 'project' => $this->project->id]));

        // A member without planer.import gets a message, nothing is written.
        $mine = $this->proposal($this->agent, 'member');
        $this->as('member')->gql(self::ADOPT_INTO, ['id' => $mine->id, 'project' => $this->project->id])
            ->assertJsonPath('data.adoptIdea.ok', false)
            ->assertJsonPath('data.adoptIdea.errors.0.path', '');

        $this->assertSame($milestones, $this->project->milestones()->count());
        $this->assertSame(IdeaState::OPEN, $idea->fresh()->status);
        $this->assertSame(IdeaState::OPEN, $mine->fresh()->status);

        // A plan proposal still goes only into its own project, with a message that says which one.
        $plan = $this->proposal($this->agent, 'owner', IdeaKind::PLAN);
        $elsewhere = Project::factory()->withMember($this->users['owner'], ProjectRole::OWNER)->create();
        $this->as('owner')->gql(self::ADOPT_INTO, ['id' => $plan->id, 'project' => $elsewhere->id])
            ->assertJsonPath('data.adoptIdea.ok', false)
            ->assertJsonPath('data.adoptIdea.errors.0.message', __('planer.import.idea_target_plan', ['project' => 'Mollo Planer']));
        $this->assertSame(IdeaState::OPEN, $plan->fresh()->status);
    }

    public function test_a_draft_that_no_longer_fits_is_not_adopted_and_says_why(): void
    {
        $idea = $this->proposal($this->agent, 'manager', IdeaKind::PLAN);
        $this->project->forceFill(['archived_at' => now()])->save();

        $this->as('manager')->gql(self::READ, ['id' => $idea->id])
            ->assertJsonPath('data.idea.isDraftValid', false)
            ->assertJsonPath('data.idea.draftProblems.0', __('ideas.proposal.project_archived', ['project' => 'Mollo Planer']));

        $this->as('manager')->gql(self::ADOPT, ['id' => $idea->id])->assertJsonPath('data.adoptIdea.ok', false);
        $this->assertSame(IdeaState::OPEN, $idea->fresh()->status);
    }

    public function test_when_a_step_of_adopting_fails_nothing_is_written(): void
    {
        $idea = $this->proposal($this->agent, 'projektleitung');
        $projects = Project::query()->count();

        // The agent cannot join: without the role Agent there is no fitting role (the third step of adopting).
        Role::query()->where('scope', 'project')->where('key', ProjectRole::AGENT->value)->delete();
        Role::forgetRegistry();

        $this->as('projektleitung')->gql(self::ADOPT, ['id' => $idea->id])->assertJsonPath('data.adoptIdea.ok', false);

        $this->assertSame($projects, Project::query()->count());
        $this->assertSame(IdeaState::OPEN, $idea->fresh()->status);
        $this->assertNull($idea->fresh()->adopted_project_id);
    }

    // ─── Discarding ──────────────────────────────────────────────────

    public function test_the_recipient_or_the_author_discards_with_a_reason(): void
    {
        $idea = $this->proposal($this->agent, 'projektleitung');

        $this->assertUnauthorized($this->as('admin')->gql(self::DISCARD, ['id' => $idea->id]));
        $this->as('projektleitung')->gql(self::DISCARD, ['id' => $idea->id, 'reason' => str_repeat('x', 501)])->assertGraphQLValidationKeys(['reason']);

        $this->as('projektleitung')->gql(self::DISCARD, ['id' => $idea->id, 'reason' => 'Gibt es schon.'])
            ->assertJsonPath('data.discardIdea.status', 'DISCARDED')
            ->assertJsonPath('data.discardIdea.discardReason', 'Gibt es schon.')
            ->assertJsonPath('data.discardIdea.discardedBy.id', (string) $this->users['projektleitung']->id);

        $this->assertFalse(Gate::forUser($this->agent)->allows('update', $idea->fresh()));
        $this->assertUnauthorized($this->as('projektleitung')->gql(self::ADOPT, ['id' => $idea->id]));

        $own = $this->proposal($this->users['member'], 'projektleitung');
        $this->as('member')->gql(self::DISCARD, ['id' => $own->id])->assertJsonPath('data.discardIdea.discardReason', null);
    }

    public function test_the_author_changes_an_open_proposal_and_the_draft_is_checked_again(): void
    {
        $idea = $this->proposal($this->users['member'], 'manager', IdeaKind::PLAN);
        $update = 'mutation ($id: ID!, $draft: String) { updateIdea(id: $id, input: {draft: $draft}) { id } }';
        $other = Milestone::factory()->create();

        $this->as('member')->gql($update, ['id' => $idea->id, 'draft' => $this->planDraft($other)])->assertGraphQLValidationKeys(['input.draft']);
        $this->as('member')->gql($update, ['id' => $idea->id, 'draft' => $this->planDraft()])->assertJsonMissingPath('errors');
    }

    public function test_a_person_of_the_draft_who_is_gone_makes_it_invalid(): void
    {
        $lea = User::factory()->create(['email' => 'lea@example.ch']);
        $draft = json_decode($this->projectDraft(), true);
        $draft['project']['members'] = [['email' => 'lea@example.ch', 'role' => 'member']];
        $idea = $this->proposal($this->agent, 'projektleitung', attributes: ['draft' => json_encode($draft)]);

        $this->as('projektleitung')->gql(self::READ, ['id' => $idea->id])->assertJsonPath('data.idea.isDraftValid', true);

        $lea->delete();

        $this->as('projektleitung')->gql(self::READ, ['id' => $idea->id])
            ->assertJsonPath('data.idea.isDraftValid', false)
            ->assertJsonPath('data.idea.draftProblems.0', __('planer.import.member_unknown_warning', ['email' => 'lea@example.ch']));
        $this->as('projektleitung')->gql(self::ADOPT, ['id' => $idea->id])->assertJsonPath('data.adoptIdea.ok', false);
        $this->assertSame(IdeaState::OPEN, $idea->fresh()->status);
    }
}
