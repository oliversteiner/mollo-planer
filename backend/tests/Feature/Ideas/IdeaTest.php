<?php

namespace Tests\Feature\Ideas;

use App\Enums\ProjectRole;
use App\Enums\TaskStatus;
use App\Models\Idea;
use App\Models\Project;
use App\Models\Task;
use App\Models\Todo;
use App\Planer\Canonical;
use Illuminate\Support\Facades\Log;
use Tests\Feature\GraphQL\GraphQLTestCase;

/**
 * Ideas (docs/auftrag-m6.md §2): private to their author, optionally tied to a project, with a draft, in the trash.
 */
class IdeaTest extends GraphQLTestCase
{
    private const CREATE = 'mutation ($in: CreateIdeaInput!) { createIdea(input: $in) { id title status draft project { id } author { id } viewerCanUpdate } }';

    private const LIST = 'query ($status: IdeaStatus, $project: ID, $author: ID) { ideas(status: $status, projectId: $project, authorId: $author, first: 50) { data { id title } paginatorInfo { total } } }';

    private function idea(string $as, array $attributes = []): Idea
    {
        return Idea::factory()->create(['user_id' => $this->users[$as]->id, ...$attributes]);
    }

    /** @return list<string> */
    private function titles(string $as, array $variables = []): array
    {
        return collect($this->as($as)->gql(self::LIST, $variables)->assertJsonMissingPath('errors')->json('data.ideas.data'))->pluck('title')->all();
    }

    private function draft(): string
    {
        return json_encode([
            'format' => 'planer-v2', 'revision' => 0,
            'project' => ['name' => 'Entwurf', 'locale' => 'de', 'members' => []],
            'milestones' => [['id' => 'm-new-1', 'title' => 'Start', 'todos' => [['id' => 't-new-1', 'title' => 'Arbeit', 'tasks' => []]]]],
        ], JSON_THROW_ON_ERROR);
    }

    // ─── Rights ──────────────────────────────────────────────────────

    public function test_whoever_has_ideas_create_makes_an_idea_and_is_its_author(): void
    {
        $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Ausschilderung']])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.createIdea.status', 'OPEN')
            ->assertJsonPath('data.createIdea.author.id', (string) $this->users['member']->id)
            ->assertJsonPath('data.createIdea.viewerCanUpdate', true);

        $this->assertSame($this->users['member']->id, Idea::query()->sole()->user_id);
    }

    public function test_without_ideas_create_nothing_is_made(): void
    {
        $this->assertUnauthorized($this->as('lesend')->gql(self::CREATE, ['in' => ['title' => 'Nicht erlaubt']]));
        $this->assertSame(0, Idea::query()->count());
    }

    public function test_others_see_no_idea_and_only_the_author_changes_it(): void
    {
        $mine = $this->idea('member', ['title' => 'Meine']);
        $this->idea('manager', ['title' => 'Fremde']);

        $this->assertSame(['Meine'], $this->titles('member'));
        $this->as('manager')->gql('query ($id: ID!) { idea(id: $id) { title } }', ['id' => $mine->id])->assertJsonPath('data.idea', null);

        $update = 'mutation ($id: ID!) { updateIdea(id: $id, input: {title: "Geändert"}) { id } }';
        $this->assertUnauthorized($this->as('manager')->gql($update, ['id' => $mine->id]));
        $this->assertUnauthorized($this->as('manager')->gql('mutation ($id: ID!) { setIdeaStatus(id: $id, status: DISCARDED) { id } }', ['id' => $mine->id]));
        $this->assertUnauthorized($this->as('manager')->gql('mutation ($id: ID!) { deleteIdea(id: $id) { id } }', ['id' => $mine->id]));
        $this->assertSame('Meine', $mine->fresh()->title);
    }

    public function test_with_ideas_view_any_an_admin_reads_and_changes_all_but_deletes_none(): void
    {
        $mine = $this->idea('member', ['title' => 'Von David']);
        $this->idea('manager', ['title' => 'Von Chiara']);

        $this->assertEqualsCanonicalizing(['Von David', 'Von Chiara'], $this->titles('admin'));
        $this->assertSame(['Von David'], $this->titles('admin', ['author' => $this->users['member']->id]));
        $this->as('admin')->gql('query ($id: ID!) { idea(id: $id) { title viewerCanUpdate } }', ['id' => $mine->id])
            ->assertJsonPath('data.idea.title', 'Von David')
            ->assertJsonPath('data.idea.viewerCanUpdate', true);
        $this->as('admin')->gql('mutation ($id: ID!) { updateIdea(id: $id, input: {title: "Admin"}) { id } }', ['id' => $mine->id])->assertJsonMissingPath('errors');
        $this->assertSame('Admin', $mine->fresh()->title);
        $this->assertUnauthorized($this->as('admin')->gql('mutation ($id: ID!) { deleteIdea(id: $id) { id } }', ['id' => $mine->id]));
    }

    public function test_the_author_filter_for_other_people_needs_ideas_view_any(): void
    {
        $this->idea('manager');

        $this->assertUnauthorized($this->as('member')->gql(self::LIST, ['author' => $this->users['manager']->id]));
        $this->as('member')->gql(self::LIST, ['author' => $this->users['member']->id])->assertJsonMissingPath('errors');
    }

    // ─── The list ────────────────────────────────────────────────────

    public function test_the_list_is_newest_first_and_filters_by_status_and_project(): void
    {
        $this->idea('member', ['title' => 'Alt', 'created_at' => now()->subDays(2)]);
        $this->idea('member', ['title' => 'Verworfen', 'status' => 'discarded', 'created_at' => now()->subDay()]);
        $this->idea('member', ['title' => 'Mit Projekt', 'project_id' => $this->project->id]);

        $this->assertSame(['Mit Projekt', 'Verworfen', 'Alt'], $this->titles('member'));
        $this->assertSame(['Verworfen'], $this->titles('member', ['status' => 'DISCARDED']));
        $this->assertSame(['Mit Projekt'], $this->titles('member', ['project' => $this->project->id]));
        $this->as('member')->gql(self::LIST)->assertJsonPath('data.ideas.paginatorInfo.total', 3);
    }

    // ─── Project and draft ───────────────────────────────────────────

    public function test_a_project_must_be_one_the_person_sees(): void
    {
        $foreign = Project::factory()->create();

        $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Fremd', 'projectId' => $foreign->id]])->assertGraphQLValidationKeys(['input.projectId']);
        $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Eigen', 'projectId' => $this->project->id]])->assertJsonPath('data.createIdea.project.id', (string) $this->project->id);
    }

    public function test_a_draft_is_checked_against_the_schema_and_stored_canonical(): void
    {
        $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Kaputt', 'draft' => '{"format":"planer-v2"}']])->assertGraphQLValidationKeys(['input.draft']);
        $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Kaputt', 'draft' => 'kein json']])->assertGraphQLValidationKeys(['input.draft']);
        $this->assertSame(0, Idea::query()->count());

        $draft = $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Gut', 'draft' => $this->draft()]])->assertJsonMissingPath('errors')->json('data.createIdea.draft');

        $this->assertSame(Canonical::text(json_decode($this->draft(), true)), $draft);
        $this->assertSame($draft, Idea::query()->sole()->draft);
    }

    public function test_updating_changes_only_what_is_given_and_null_empties_a_field(): void
    {
        $idea = $this->idea('member', ['title' => 'Vorher', 'project_id' => $this->project->id, 'draft' => Canonical::text(json_decode($this->draft(), true))]);

        $this->as('member')->gql('mutation ($id: ID!) { updateIdea(id: $id, input: {title: "Nachher"}) { id } }', ['id' => $idea->id])->assertJsonMissingPath('errors');
        $this->assertSame(['Nachher', $this->project->id], [$idea->fresh()->title, $idea->fresh()->project_id]);
        $this->assertNotNull($idea->fresh()->draft);

        $this->as('member')->gql('mutation ($id: ID!) { updateIdea(id: $id, input: {projectId: null, draft: null}) { id } }', ['id' => $idea->id])->assertJsonMissingPath('errors');
        $this->assertNull($idea->fresh()->project_id);
        $this->assertNull($idea->fresh()->draft);
    }

    public function test_the_status_is_set_by_the_author(): void
    {
        $idea = $this->idea('member');

        $this->as('member')->gql('mutation ($id: ID!) { setIdeaStatus(id: $id, status: DISCARDED) { status } }', ['id' => $idea->id])->assertJsonPath('data.setIdeaStatus.status', 'DISCARDED');
        $this->as('member')->gql('mutation ($id: ID!) { setIdeaStatus(id: $id, status: OPEN) { status } }', ['id' => $idea->id])->assertJsonPath('data.setIdeaStatus.status', 'OPEN');
    }

    public function test_ideas_do_not_count_as_a_revision_of_a_project(): void
    {
        $before = (int) $this->project->fresh()->planer_revision;

        $idea = $this->as('member')->gql(self::CREATE, ['in' => ['title' => 'Still', 'projectId' => $this->project->id]])->json('data.createIdea.id');
        $this->as('member')->gql('mutation ($id: ID!) { setIdeaStatus(id: $id, status: DISCARDED) { id } }', ['id' => $idea]);

        $this->assertSame($before, (int) $this->project->fresh()->planer_revision);
    }

    // ─── Trash ───────────────────────────────────────────────────────

    public function test_deleting_goes_to_the_trash_where_only_the_author_sees_and_restores_it(): void
    {
        $idea = $this->idea('member', ['title' => 'Weg']);

        $deletionId = $this->as('member')->gql('mutation ($id: ID!) { deleteIdea(id: $id) { deletionId } }', ['id' => $idea->id])->json('data.deleteIdea.deletionId');
        $this->assertNotNull($deletionId);
        $this->assertSame([], $this->titles('member'));

        $trash = 'query { trash { type title deletionId viewerCanRestore viewerCanPurge project { id } } }';
        $this->as('member')->gql($trash)->assertJsonPath('data.trash.0.type', 'IDEA')->assertJsonPath('data.trash.0.title', 'Weg')->assertJsonPath('data.trash.0.viewerCanRestore', true)->assertJsonPath('data.trash.0.project', null);
        $this->as('manager')->gql($trash)->assertJsonPath('data.trash', []);
        $this->as('admin')->gql($trash)->assertJsonPath('data.trash', []);

        $restore = 'mutation ($d: ID!) { restoreFromTrash(deletionId: $d) { type title } }';
        $this->assertUnauthorized($this->as('manager')->gql($restore, ['d' => $deletionId]));
        $this->as('member')->gql($restore, ['d' => $deletionId])->assertJsonPath('data.restoreFromTrash.title', 'Weg');
        $this->assertSame(['Weg'], $this->titles('member'));
    }

    public function test_the_trash_names_the_project_of_an_idea_and_lists_the_newest_deletion_first(): void
    {
        $first = $this->idea('member', ['title' => 'Zuerst', 'project_id' => $this->project->id]);
        $second = $this->idea('member', ['title' => 'Danach']);
        $delete = 'mutation ($id: ID!) { deleteIdea(id: $id) { deletionId } }';

        $this->as('member')->gql($delete, ['id' => $first->id]);
        $this->travel(1)->minute();
        $this->as('member')->gql($delete, ['id' => $second->id]);

        $items = $this->as('member')->gql('query { trash { title project { id } } }')->assertJsonMissingPath('errors')->json('data.trash');

        $this->assertSame(['Danach', 'Zuerst'], array_column($items, 'title'));
        $this->assertNull($items[0]['project']);
        $this->assertSame((string) $this->project->id, $items[1]['project']['id']);
    }

    public function test_discarding_an_own_idea_keeps_the_optional_reason_and_reopening_clears_it(): void
    {
        $idea = $this->idea('member');
        $mutation = 'mutation ($id: ID!, $s: IdeaStatus!, $r: String) { setIdeaStatus(id: $id, status: $s, reason: $r) { status discardReason discardedBy { name } } }';

        $this->as('member')->gql($mutation, ['id' => $idea->id, 's' => 'DISCARDED', 'r' => '  Zu gross  '])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.setIdeaStatus.discardReason', 'Zu gross')
            ->assertJsonPath('data.setIdeaStatus.discardedBy.name', $this->users['member']->name);
        $this->as('member')->gql($mutation, ['id' => $idea->id, 's' => 'OPEN'])
            ->assertJsonPath('data.setIdeaStatus.discardReason', null)
            ->assertJsonPath('data.setIdeaStatus.discardedBy', null);
        $this->as('member')->gql($mutation, ['id' => $idea->id, 's' => 'DISCARDED'])->assertJsonPath('data.setIdeaStatus.discardReason', null);
        $this->as('member')->gql($mutation, ['id' => $idea->id, 's' => 'DISCARDED', 'r' => str_repeat('x', 501)])->assertJsonPath('errors.0.message', fn ($m) => $m !== '');
    }

    public function test_the_author_can_remove_an_idea_for_good(): void
    {
        $idea = $this->idea('member');
        $deletionId = $this->as('member')->gql('mutation ($id: ID!) { deleteIdea(id: $id) { deletionId } }', ['id' => $idea->id])->json('data.deleteIdea.deletionId');

        $this->assertUnauthorized($this->as('manager')->gql('mutation ($d: ID!) { purgeFromTrash(deletionId: $d) }', ['d' => $deletionId]));
        $this->as('member')->gql('mutation ($d: ID!) { purgeFromTrash(deletionId: $d) }', ['d' => $deletionId])->assertJsonPath('data.purgeFromTrash', true);
        $this->assertNull(Idea::withTrashed()->find($idea->id));
    }

    public function test_deleting_the_person_or_the_project_keeps_or_removes_ideas_as_the_concept_says(): void
    {
        $inProject = $this->idea('member', ['project_id' => $this->project->id]);
        $this->project->forceDelete();
        $this->assertNull($inProject->fresh()->project_id, 'the project goes, the idea stays');

        $this->users['member']->delete();
        $this->assertNull(Idea::query()->find($inProject->id), 'the person goes, the ideas with them');
    }

    // ─── Auftrag 90: change, share with the project, filter ──────────

    private const UPDATE = 'mutation ($id: ID!, $in: UpdateIdeaInput!) { updateIdea(id: $id, input: $in) { id title visibleToProject project { id } updatedAt } }';

    private const FILTER = 'query ($ids: [ID!], $none: Boolean) { ideas(projectIds: $ids, withoutProject: $none, first: 50) { data { title } } }';

    public function test_an_adopted_idea_is_locked_with_a_message(): void
    {
        $idea = $this->idea('member', ['status' => 'adopted']);

        $this->as('member')->gql(self::UPDATE, ['id' => $idea->id, 'in' => ['title' => 'Neu']])
            ->assertJsonPath('errors.0.message', __('ideas.adopted_locked'));
        $this->assertNotSame('Neu', $idea->fresh()->title);
        $this->as('member')->gql('mutation ($id: ID!) { setIdeaStatus(id: $id, status: OPEN) { status } }', ['id' => $idea->id])->assertJsonPath('data.setIdeaStatus.status', 'OPEN');
        $this->as('member')->gql(self::UPDATE, ['id' => $idea->id, 'in' => ['title' => 'Neu']])->assertJsonMissingPath('errors');
    }

    public function test_the_project_changes_only_to_one_the_person_sees(): void
    {
        $idea = $this->idea('member');
        $foreign = Project::factory()->create();

        $this->as('member')->gql(self::UPDATE, ['id' => $idea->id, 'in' => ['projectId' => $foreign->id]])->assertGraphQLValidationKeys(['input.projectId']);
        $this->as('member')->gql(self::UPDATE, ['id' => $idea->id, 'in' => ['projectId' => $this->project->id]])->assertJsonPath('data.updateIdea.project.id', (string) $this->project->id);
    }

    public function test_an_idea_shown_to_the_project_is_read_by_its_members_but_not_changed(): void
    {
        $shared = $this->idea('member', ['title' => 'Offen', 'project_id' => $this->project->id, 'visible_to_project' => true]);
        $this->idea('member', ['title' => 'Privat', 'project_id' => $this->project->id]);

        $this->assertSame(['Offen'], $this->titles('manager'));
        $this->assertSame([], $this->titles('lesend'));
        $this->assertUnauthorized($this->as('manager')->gql(self::UPDATE, ['id' => $shared->id, 'in' => ['title' => 'Fremd']]));
    }

    public function test_sharing_needs_a_project_and_ends_with_it(): void
    {
        $idea = $this->idea('member');

        $this->as('member')->gql(self::UPDATE, ['id' => $idea->id, 'in' => ['visibleToProject' => true]])->assertGraphQLValidationKeys(['input.visibleToProject']);

        $this->as('member')->gql(self::UPDATE, ['id' => $idea->id, 'in' => ['projectId' => $this->project->id, 'visibleToProject' => true]])->assertJsonPath('data.updateIdea.visibleToProject', true);
        $this->as('member')->gql(self::UPDATE, ['id' => $idea->id, 'in' => ['projectId' => null]])->assertJsonPath('data.updateIdea.visibleToProject', false);
    }

    public function test_the_list_filters_by_projects_and_without_a_project(): void
    {
        $other = Project::factory()->withMember($this->users['member'], ProjectRole::MEMBER)->create();
        $this->idea('member', ['title' => 'A', 'project_id' => $this->project->id]);
        $this->idea('member', ['title' => 'B', 'project_id' => $other->id]);
        $this->idea('member', ['title' => 'C']);

        $this->assertEqualsCanonicalizing(['A'], $this->titles('member', ['project' => $this->project->id]));
        $this->assertEqualsCanonicalizing(['A', 'B'], collect($this->as('member')->gql(self::FILTER, ['ids' => [$this->project->id, $other->id]])->json('data.ideas.data'))->pluck('title')->all());
        $this->assertEqualsCanonicalizing(['A', 'C'], collect($this->as('member')->gql(self::FILTER, ['ids' => [$this->project->id], 'none' => true])->json('data.ideas.data'))->pluck('title')->all());
        $this->assertEqualsCanonicalizing(['C'], collect($this->as('member')->gql(self::FILTER, ['none' => true])->json('data.ideas.data'))->pluck('title')->all());
    }

    public function test_the_filter_options_list_only_projects_with_ideas_the_person_reads(): void
    {
        $this->idea('member', ['project_id' => $this->project->id]);
        $this->idea('member');
        $this->idea('manager', ['project_id' => $this->project->id]);

        $this->as('member')->gql('{ ideaFilterOptions { projects { project { id } count } withoutProjectCount } }')
            ->assertJsonPath('data.ideaFilterOptions.projects.0.project.id', (string) $this->project->id)
            ->assertJsonPath('data.ideaFilterOptions.projects.0.count', 1)
            ->assertJsonCount(1, 'data.ideaFilterOptions.projects')
            ->assertJsonPath('data.ideaFilterOptions.withoutProjectCount', 1);
    }

    public function test_the_filter_options_count_what_the_chosen_status_shows(): void
    {
        $this->idea('member', ['project_id' => $this->project->id]);
        $this->idea('member', ['project_id' => $this->project->id, 'status' => 'discarded']);
        $this->idea('member', ['status' => 'discarded']);

        $query = 'query ($s: IdeaStatus) { ideaFilterOptions(status: $s) { projects { count } withoutProjectCount } }';

        $this->as('member')->gql($query)
            ->assertJsonPath('data.ideaFilterOptions.projects.0.count', 2)
            ->assertJsonPath('data.ideaFilterOptions.withoutProjectCount', 1);
        $this->as('member')->gql($query, ['s' => 'OPEN'])
            ->assertJsonPath('data.ideaFilterOptions.projects.0.count', 1)
            ->assertJsonPath('data.ideaFilterOptions.withoutProjectCount', 0);
        $this->as('member')->gql($query, ['s' => 'DISCARDED'])
            ->assertJsonPath('data.ideaFilterOptions.projects.0.count', 1)
            ->assertJsonPath('data.ideaFilterOptions.withoutProjectCount', 1);
    }

    public function test_the_project_counts_its_open_ideas_the_person_reads(): void
    {
        $this->idea('member', ['project_id' => $this->project->id, 'visible_to_project' => true]);
        $this->idea('member', ['project_id' => $this->project->id, 'visible_to_project' => true, 'status' => 'discarded']);
        $this->idea('member', ['project_id' => $this->project->id]);

        $this->as('manager')->gql('query ($id: ID!) { project(id: $id) { openIdeasCount } }', ['id' => $this->project->id])->assertJsonPath('data.project.openIdeasCount', 1);
        $this->as('member')->gql('query ($id: ID!) { project(id: $id) { openIdeasCount } }', ['id' => $this->project->id])->assertJsonPath('data.project.openIdeasCount', 2);
    }

    public function test_the_project_counts_its_tasks_with_the_status_idea(): void
    {
        $todo = Todo::factory()->create(['project_id' => $this->project->id]);
        Task::factory()->for($this->todo)->count(2)->create(['status' => TaskStatus::IDEA]);
        Task::factory()->for($this->todo)->create(['status' => TaskStatus::OPEN]);

        $this->as('member')->gql('query ($id: ID!) { project(id: $id) { ideaTasksCount } }', ['id' => $this->project->id])->assertJsonPath('data.project.ideaTasksCount', 2);
    }

    public function test_a_stale_if_updated_at_saves_nothing(): void
    {
        $idea = $this->idea('member', ['title' => 'Vorher']);
        $seen = $idea->fresh()->updated_at->toIso8601String();

        $this->travel(5)->seconds();
        $this->as('admin')->gql(self::UPDATE, ['id' => $idea->id, 'in' => ['title' => 'Vom Admin']])->assertJsonMissingPath('errors');
        $this->as('member')->gql(self::UPDATE, ['id' => $idea->id, 'in' => ['title' => 'Von mir', 'ifUpdatedAt' => $seen]])->assertGraphQLValidationKeys(['input.ifUpdatedAt']);
        $this->assertSame('Vom Admin', $idea->fresh()->title);

        $current = $idea->fresh()->updated_at->toIso8601String();
        $this->as('member')->gql(self::UPDATE, ['id' => $idea->id, 'in' => ['title' => 'Von mir', 'ifUpdatedAt' => $current]])->assertJsonMissingPath('errors');
        $this->assertSame('Von mir', $idea->fresh()->title);
    }

    public function test_a_change_is_logged_with_channel_and_account_but_without_values(): void
    {
        Log::spy();
        $idea = $this->idea('member');

        $this->as('admin')->gql(self::UPDATE, ['id' => $idea->id, 'in' => ['title' => 'Geheim geändert']])->assertJsonMissingPath('errors');

        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'idea.updated'
            && $context['channel'] === 'ui' && $context['user_id'] === $this->users['admin']->id && $context['idea_id'] === $idea->id
            && in_array('title', $context['fields'], true) && ! str_contains(json_encode($context), 'Geheim'))->once();
    }
}
