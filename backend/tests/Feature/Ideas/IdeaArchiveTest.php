<?php

namespace Tests\Feature\Ideas;

use App\Enums\IdeaState;
use App\Models\Idea;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Todo;
use App\Services\IdeaProposals;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\GraphQL\GraphQLTestCase;

/**
 * The archive of ideas and what an idea was implemented with (Auftrag 110).
 */
class IdeaArchiveTest extends GraphQLTestCase
{
    private const FIELDS = '{ id status archivedAt adoptedAt implementedRef implementedAt viewerCanArchive todos { id } }';

    private const MARK = 'mutation ($id: ID!, $ref: String, $at: Date, $todo: ID) { markIdeaImplemented(id: $id, implementedRef: $ref, implementedAt: $at, todoId: $todo) '.self::FIELDS.' }';

    private function idea(string $as, array $attributes = []): Idea
    {
        return Idea::factory()->create(['user_id' => $this->users[$as]->id, ...$attributes]);
    }

    private function archive(string $as, Idea $idea, bool $on = true)
    {
        return $this->as($as)->gql('mutation ($id: ID!) { '.($on ? 'archiveIdea' : 'unarchiveIdea').'(id: $id) { id status archivedAt } }', ['id' => $idea->id]);
    }

    /** @return list<string> */
    private function titles(string $as, string $arguments = ''): array
    {
        return $this->as($as)->gql('{ ideas(first: 50'.$arguments.') { data { title } } }')->assertJsonMissingPath('errors')->json('data.ideas.data.*.title');
    }

    private function draft(): string
    {
        return json_encode([
            'format' => 'planer-v2', 'revision' => 0,
            'project' => ['name' => 'Entwurf', 'locale' => 'de', 'members' => []],
            'milestones' => [['id' => 'm-new-1', 'title' => 'Start', 'todos' => [['id' => 't-new-1', 'title' => 'Arbeit', 'tasks' => []]]]],
        ], JSON_THROW_ON_ERROR);
    }

    // ─── Archive and back ────────────────────────────────────────────

    public function test_every_idea_goes_to_the_archive_and_comes_back_with_its_status(): void
    {
        foreach (IdeaState::cases() as $state) {
            $idea = $this->idea('member', ['status' => $state]);

            $this->assertNotNull($this->archive('member', $idea)->assertJsonMissingPath('errors')->json('data.archiveIdea.archivedAt'));
            $this->assertSame($state, $idea->fresh()->status);

            $this->archive('member', $idea, false)->assertJsonMissingPath('errors')->assertJsonPath('data.unarchiveIdea.archivedAt', null);
            $this->assertSame($state, $idea->fresh()->status);
        }
    }

    public function test_archiving_again_keeps_the_first_time(): void
    {
        $idea = $this->idea('member', ['archived_at' => '2026-12-01 10:00:00']);
        $this->archive('member', $idea)->assertJsonMissingPath('errors');

        $this->assertSame('2026-12-01 10:00:00', $idea->fresh()->archived_at->format('Y-m-d H:i:s'));
    }

    public function test_the_author_the_recipient_and_admins_archive_nobody_else(): void
    {
        $shared = $this->idea('member', ['project_id' => $this->project->id, 'visible_to_project' => true]);
        $this->assertUnauthorized($this->archive('manager', $shared));
        $this->assertUnauthorized($this->archive('manager', $shared, false));
        $this->assertUnauthorized($this->as('manager')->gql(self::MARK, ['id' => $shared->id, 'ref' => 'x']));
        $this->assertNull($shared->fresh()->archived_at);
        $this->as('manager')->gql('query ($id: ID!) { idea(id: $id) { viewerCanArchive } }', ['id' => $shared->id])->assertJsonPath('data.idea.viewerCanArchive', false);

        $proposal = $this->idea('member', ['addressed_to_user_id' => $this->users['manager']->id, 'kind' => 'project']);
        $this->archive('manager', $proposal)->assertJsonMissingPath('errors');
        $this->archive('admin', $shared)->assertJsonMissingPath('errors');
    }

    public function test_lists_and_numbers_leave_the_archive_out_unless_it_is_asked_for(): void
    {
        $here = ['project_id' => $this->project->id, 'visible_to_project' => true];
        $this->idea('member', ['title' => 'Offen', ...$here]);
        $this->idea('member', ['title' => 'Archiviert', 'archived_at' => now(), ...$here]);

        $this->assertSame(['Offen'], $this->titles('member'));
        $this->assertSame(['Offen'], $this->titles('member', ', status: OPEN'));
        $this->assertSame(['Archiviert'], $this->titles('member', ', archived: true'));

        foreach (['' => 1, '(archived: true)' => 1, '(archived: true, status: DISCARDED)' => 0] as $arguments => $count) {
            $projects = $this->as('member')->gql('{ ideaFilterOptions'.$arguments.' { projects { count } } }')->json('data.ideaFilterOptions.projects');
            $this->assertSame($count, (int) ($projects[0]['count'] ?? 0), $arguments);
        }

        $this->as('member')->gql('query ($id: ID!) { project(id: $id) { openIdeasCount } }', ['id' => $this->project->id])->assertJsonPath('data.project.openIdeasCount', 1);
    }

    public function test_the_archive_starts_with_what_was_archived_last(): void
    {
        $this->idea('member', ['title' => 'Alt', 'created_at' => '2026-01-01', 'archived_at' => '2026-12-31 10:00:00']);
        $this->idea('member', ['title' => 'Neu', 'created_at' => '2026-12-01', 'archived_at' => '2026-12-02 10:00:00']);

        $this->assertSame(['Alt', 'Neu'], $this->titles('member', ', archived: true'));
    }

    public function test_the_todos_of_an_idea_are_only_those_the_reader_may_see(): void
    {
        $idea = $this->idea('owner', ['addressed_to_user_id' => $this->users['stranger']->id, 'kind' => 'project']);
        $this->todo->forceFill(['idea_id' => $idea->id])->saveQuietly();
        $read = fn (string $as) => $this->as($as)->gql('query ($id: ID!) { idea(id: $id) { id todos { id } } }', ['id' => $idea->id])->assertJsonMissingPath('errors');

        $read('owner')->assertJsonCount(1, 'data.idea.todos');
        $read('stranger')->assertJsonPath('data.idea.id', (string) $idea->id)->assertJsonCount(0, 'data.idea.todos');
    }

    public function test_an_archived_proposal_no_longer_waits_for_an_answer(): void
    {
        $this->idea('member', ['addressed_to_user_id' => $this->users['manager']->id, 'kind' => 'project']);
        $this->idea('member', ['addressed_to_user_id' => $this->users['manager']->id, 'kind' => 'project', 'archived_at' => now()]);

        $this->as('manager')->gql('{ me { openProposalsForMe } }')->assertJsonPath('data.me.openProposalsForMe', 1);
    }

    // ─── Adopting archives, on every way ─────────────────────────────

    public function test_setting_the_status_to_adopted_archives_and_reopening_leaves_it_there(): void
    {
        $idea = $this->idea('member', ['implemented_ref' => 'Auftrag 90', 'implemented_at' => '2026-12-14']);
        $set = fn (string $status) => $this->as('member')->gql('mutation ($id: ID!, $s: IdeaStatus!) { setIdeaStatus(id: $id, status: $s) { id } }', ['id' => $idea->id, 's' => $status])->assertJsonMissingPath('errors');

        $set('ADOPTED');
        $this->assertNotNull($idea->fresh()->archived_at);
        $this->assertSame('Auftrag 90', $idea->fresh()->implemented_ref);

        // Brought back by hand: saving the same status again does not archive it once more.
        $this->archive('member', $idea, false);
        $set('ADOPTED');
        $this->assertNull($idea->fresh()->archived_at);

        $this->archive('member', $idea);
        $set('OPEN');
        $this->assertNotNull($idea->fresh()->archived_at);
        $this->assertNull($idea->fresh()->implemented_ref);
        $this->assertNull($idea->fresh()->implemented_at);
    }

    public function test_adopting_a_proposal_archives_it_but_not_its_dry_run(): void
    {
        $lead = $this->users['admin'];
        $idea = $this->idea('member', ['addressed_to_user_id' => $lead->id, 'kind' => 'project']);
        $idea->draft = $this->draft();
        $idea->save();

        $this->assertTrue(app(IdeaProposals::class)->adopt($idea, $lead, null, true)->ok());
        $this->assertNull($idea->fresh()->archived_at);
        $this->assertTrue(app(IdeaProposals::class)->adopt($idea->fresh(), $lead, null, false)->ok());
        $this->assertNotNull($idea->fresh()->archived_at);
    }

    public function test_importing_a_plan_made_from_an_idea_archives_it(): void
    {
        $idea = $this->idea('admin');

        $this->as('admin')->gql('mutation ($d: String!, $i: ID) { importPlan(document: $d, ideaId: $i, mode: PARTIAL) { ok } }', ['d' => $this->draft(), 'i' => $idea->id])
            ->assertJsonMissingPath('errors')->assertJsonPath('data.importPlan.ok', true);

        $this->assertSame(IdeaState::ADOPTED, $idea->fresh()->status);
        $this->assertNotNull($idea->fresh()->archived_at);
    }

    // ─── Implemented by hand ─────────────────────────────────────────

    public function test_an_idea_is_marked_as_implemented_with_a_reference(): void
    {
        Log::spy();
        $idea = $this->idea('member', ['status' => IdeaState::DISCARDED, 'discard_reason' => 'Später', 'discarded_at' => now()]);

        $this->as('member')->gql(self::MARK, ['id' => $idea->id, 'ref' => ' Auftrag 90 ', 'at' => '2026-12-14'])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.markIdeaImplemented.status', 'ADOPTED')
            ->assertJsonPath('data.markIdeaImplemented.implementedRef', 'Auftrag 90')
            ->assertJsonPath('data.markIdeaImplemented.implementedAt', '2026-12-14');

        $fresh = $idea->fresh();
        $this->assertNotNull($fresh->archived_at);
        $this->assertNotNull($fresh->adopted_at);
        $this->assertNull($fresh->discard_reason);
        Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $message === 'idea.updated' && in_array('implemented_ref', $context['fields'], true))->once();

        // A field that is not given stays.
        $this->as('member')->gql('mutation ($id: ID!) { markIdeaImplemented(id: $id, implementedAt: "2026-12-15") { implementedRef implementedAt } }', ['id' => $idea->id])
            ->assertJsonPath('data.markIdeaImplemented', ['implementedRef' => 'Auftrag 90', 'implementedAt' => '2026-12-15']);
    }

    #[TestWith([IdeaState::OPEN])]
    #[TestWith([IdeaState::DISCARDED])]
    public function test_until_it_is_adopted_only_its_recipient_marks_a_proposal_as_implemented(IdeaState $status): void
    {
        $proposal = $this->idea('member', ['addressed_to_user_id' => $this->users['manager']->id, 'kind' => 'project', 'project_id' => $this->project->id, 'visible_to_project' => true, 'status' => $status]);
        $mark = fn (string $as) => $this->as($as)->gql(self::MARK, ['id' => $proposal->id, 'ref' => 'Auftrag 90']);
        $may = fn (string $as) => $this->as($as)->gql('query ($id: ID!) { idea(id: $id) { viewerCanMarkImplemented } }', ['id' => $proposal->id])->json('data.idea.viewerCanMarkImplemented');

        // The author and an admin see it, with the reason; a member it is shown to and a stranger are refused as everywhere.
        foreach (['member', 'admin'] as $as) {
            $this->assertFalse($may($as), $as);
            $mark($as)->assertJsonPath('errors.0.message', __('ideas.implemented_by_recipient'));
        }
        $this->assertFalse($may('owner'));
        $this->assertUnauthorized($mark('owner'));
        $this->assertUnauthorized($mark('stranger'));
        $this->assertSame([$status, null, null], [$proposal->fresh()->status, $proposal->fresh()->archived_at, $proposal->fresh()->implemented_ref]);

        // The archive changes nothing about it.
        $this->archive('member', $proposal)->assertJsonMissingPath('errors');
        $mark('member')->assertJsonPath('data.markIdeaImplemented', null);

        $this->assertTrue($may('manager'));
        $mark('manager')->assertJsonMissingPath('errors')->assertJsonPath('data.markIdeaImplemented.status', 'ADOPTED');

        // Adopted: the author adds the reference later, as before.
        foreach (['member', 'admin'] as $as) {
            $this->assertTrue($may($as), $as);
            $mark($as)->assertJsonMissingPath('errors');
        }
        $this->assertUnauthorized($mark('owner'));
    }

    public function test_an_idea_is_marked_as_implemented_with_a_todo(): void
    {
        $idea = $this->idea('owner');

        $this->as('owner')->gql(self::MARK, ['id' => $idea->id, 'todo' => $this->todo->id])
            ->assertJsonMissingPath('errors')
            ->assertJsonPath('data.markIdeaImplemented.todos', [['id' => (string) $this->todo->id]]);
        $this->assertSame($idea->id, (int) $this->todo->fresh()->idea_id);

        // The todo is there now: neither a reference nor a todo is needed again.
        $this->as('owner')->gql(self::MARK, ['id' => $idea->id])->assertJsonMissingPath('errors');
    }

    public function test_without_a_reference_and_a_todo_nothing_is_marked(): void
    {
        $idea = $this->idea('member');

        foreach ([[], ['ref' => '  ']] as $given) {
            $this->as('member')->gql(self::MARK, ['id' => $idea->id, ...$given])
                ->assertJsonPath('errors.0.extensions.validation.implementedRef.0', __('ideas.implemented_with_required'));
        }

        $this->assertSame(IdeaState::OPEN, $idea->fresh()->status);
        $this->assertNull($idea->fresh()->archived_at);
    }

    public function test_only_a_todo_the_person_may_change_and_of_no_other_idea_is_linked(): void
    {
        $idea = $this->idea('stranger');
        $refused = fn (string $as, Idea $of, Todo $todo, string $text) => $this->as($as)->gql(self::MARK, ['id' => $of->id, 'ref' => 'x', 'todo' => $todo->id])
            ->assertJsonPath('errors.0.extensions.validation.todoId.0', __($text));

        $refused('stranger', $idea, $this->todo, 'ideas.todo_unknown');
        $this->assertSame(IdeaState::OPEN, $idea->fresh()->status, 'Nothing of it is kept.');

        $archived = Project::factory()->create(['archived_at' => now()]);
        $archived->members()->attach($this->users['owner'], ['role' => 'owner']);
        $old = Todo::factory()->for(Milestone::factory()->for($archived))->create();
        $refused('owner', $this->idea('owner'), $old, 'ideas.todo_unknown');

        $this->todo->forceFill(['idea_id' => $this->idea('owner')->id])->saveQuietly();
        $refused('owner', $this->idea('owner'), $this->todo, 'ideas.todo_of_other_idea');
    }

    // ─── Migration ───────────────────────────────────────────────────

    #[Group('mariadb')]
    public function test_the_migration_archives_only_ideas_adopted_before(): void
    {
        $adopted = $this->idea('member', ['status' => IdeaState::ADOPTED, 'adopted_at' => '2026-12-14 09:00:00', 'updated_at' => '2026-12-20 09:00:00']);
        $noTime = $this->idea('member', ['status' => IdeaState::ADOPTED, 'updated_at' => '2026-12-21 09:00:00']);
        $open = $this->idea('member');
        $discarded = $this->idea('member', ['status' => IdeaState::DISCARDED]);

        $sql = collect(DB::pretend(function (): void {
            (require database_path('migrations/2027_01_01_100000_add_archive_and_implementation_to_ideas_table.php'))->up();
        }))->pluck('query')->filter(fn (string $query): bool => str_starts_with($query, 'update'))->sole();
        DB::update(str_replace('?', "'adopted'", $sql));

        $this->assertSame('2026-12-14 09:00:00', $adopted->fresh()->archived_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-20 09:00:00', $adopted->fresh()->updated_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-21 09:00:00', $noTime->fresh()->archived_at->format('Y-m-d H:i:s'));
        $this->assertNull($open->fresh()->archived_at);
        $this->assertNull($discarded->fresh()->archived_at);
    }
}
