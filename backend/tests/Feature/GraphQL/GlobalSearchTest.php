<?php

namespace Tests\Feature\GraphQL;

use App\Models\Document;
use App\Models\Idea;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;

/**
 * Search by reference (Auftrag 127 A): what the person may see is found, everything else is missing, and "does not
 * exist" looks the same as "no access".
 */
#[Group('mariadb')]
class GlobalSearchTest extends GraphQLTestCase
{
    private const SEARCH = 'query ($q: String!, $p: ID) { globalSearch(query: $q, projectId: $p) { refs { kind id ref title context projectId status trashed archived } missing } }';

    /** @return array{refs: list<array<string, mixed>>, missing: list<string>} */
    private function search(string $user, string $query, ?int $projectId = null): array
    {
        return $this->as($user)->gql(self::SEARCH, ['q' => $query, 'p' => $projectId])
            ->assertJsonMissingPath('errors')
            ->json('data.globalSearch');
    }

    public function test_it_finds_a_task_with_its_context(): void
    {
        $result = $this->search('member', 'k-'.$this->task->id);

        $this->assertSame([], $result['missing']);
        $this->assertCount(1, $result['refs']);
        $this->assertSame([
            'kind' => 'task',
            'id' => (string) $this->task->id,
            'ref' => 'k-'.$this->task->id,
            'title' => $this->task->title,
            'context' => $this->project->name.' › '.$this->milestone->title.' › '.$this->todo->title,
            'projectId' => (string) $this->project->id,
            'status' => 'open',
            'trashed' => false,
            'archived' => false,
        ], $result['refs'][0]);
    }

    public function test_it_finds_every_kind_by_its_prefix(): void
    {
        $idea = Idea::factory()->create(['user_id' => $this->users['owner']->id]);
        $document = Document::factory()->create(['project_id' => $this->project->id, 'owner_id' => $this->users['member']->id]);

        $query = implode(' ', ['k'.$this->task->id, 't '.$this->todo->id, 'm-'.$this->milestone->id, 'P'.$this->project->id, 'i-'.$idea->id, 'd'.$document->id]);
        $result = $this->search('owner', $query);

        $this->assertSame(['task', 'todo', 'milestone', 'project', 'idea', 'document'], array_column($result['refs'], 'kind'));
        $this->assertSame([], $result['missing']);
    }

    public function test_all_three_spellings_find_the_same_thing(): void
    {
        foreach (['k-', 'k', 'k ', 'K-', 'K'] as $form) {
            $this->assertSame(['k-'.$this->task->id], array_column($this->search('member', $form.$this->task->id)['refs'], 'ref'), "spelling «{$form}»");
        }
    }

    public function test_a_thing_without_access_looks_like_one_that_does_not_exist(): void
    {
        $strangerSees = $this->search('stranger', 'k-'.$this->task->id.' k-999999');

        $this->assertSame([], $strangerSees['refs']);
        $this->assertSame(['k-'.$this->task->id, 'k-999999'], $strangerSees['missing']);

        foreach (['t-'.$this->todo->id, 'm-'.$this->milestone->id, 'p-'.$this->project->id] as $ref) {
            $this->assertSame([], $this->search('stranger', $ref)['refs'], $ref);
        }
    }

    public function test_ideas_and_documents_follow_their_own_rules(): void
    {
        $private = Idea::factory()->create(['user_id' => $this->users['owner']->id]);
        $document = Document::factory()->create(['project_id' => $this->project->id, 'owner_id' => $this->users['owner']->id]);

        $this->assertSame([], $this->search('stranger', 'i-'.$private->id.' d-'.$document->id)['refs']);
        $this->assertCount(1, $this->search('owner', 'i-'.$private->id)['refs']);
        $this->assertCount(1, $this->search('owner', 'd-'.$document->id)['refs']);
    }

    public function test_a_deleted_task_shows_only_to_those_who_see_the_trash(): void
    {
        $this->task->delete();

        $owner = $this->search('owner', 'k-'.$this->task->id);
        $this->assertTrue($owner['refs'][0]['trashed']);

        $this->assertSame([], $this->search('member', 'k-'.$this->task->id)['refs']);
        $this->assertSame([], $this->search('stranger', 'k-'.$this->task->id)['refs']);
    }

    public function test_deleted_things_of_every_kind_follow_the_trash_rule(): void
    {
        $idea = Idea::factory()->create(['user_id' => $this->users['owner']->id]);
        $document = Document::factory()->create(['project_id' => $this->project->id, 'owner_id' => $this->users['owner']->id]);
        $this->todo->delete();
        $this->milestone->delete();
        $document->delete();
        $idea->delete();

        $query = implode(' ', ['t'.$this->todo->id, 'm-'.$this->milestone->id, 'd'.$document->id, 'i'.$idea->id]);
        $owner = $this->search('owner', $query);

        $this->assertSame(['todo', 'milestone', 'document', 'idea'], array_column($owner['refs'], 'kind'));
        $this->assertSame([true, true, true, true], array_column($owner['refs'], 'trashed'));

        // A member without the trash right, and a stranger, see none of them; a deleted idea is private.
        $this->assertSame([], $this->search('member', $query)['refs']);
        $this->assertSame([], $this->search('stranger', $query)['refs']);
    }

    public function test_a_deleted_project_shows_to_those_who_may_bring_it_back(): void
    {
        $this->project->delete();

        $this->assertTrue($this->search('owner', 'p-'.$this->project->id)['refs'][0]['trashed'] ?? false);
        $this->assertSame([], $this->search('member', 'p-'.$this->project->id)['refs']);
    }

    public function test_a_milestone_found_by_number_and_by_id_shows_once(): void
    {
        $result = $this->search('member', 'M1 m-'.$this->milestone->id, $this->project->id);

        $this->assertSame(['m-'.$this->milestone->id], array_column($result['refs'], 'ref'));
    }

    public function test_a_hit_in_an_archived_project_says_so(): void
    {
        $this->project->forceFill(['archived_at' => now()])->save();

        $this->assertTrue($this->search('member', 'k-'.$this->task->id)['refs'][0]['archived']);
    }

    public function test_several_references_and_a_range_keep_the_order_of_the_text(): void
    {
        $tasks = Task::factory()->count(3)->for($this->todo)->create();
        $first = $tasks->first()->id;
        $last = $tasks->last()->id;

        $result = $this->search('owner', "Fix (t-{$this->todo->id}) k-{$first}..k-{$last} k-{$first} k-new-1");

        $this->assertSame(['t-'.$this->todo->id, ...$tasks->map(fn (Task $task): string => 'k-'.$task->id)->all()], array_column($result['refs'], 'ref'));
        $this->assertSame([], $result['missing']);
    }

    public function test_at_most_ten_references_are_read(): void
    {
        $result = $this->search('owner', 'k-1..k-500');

        $this->assertCount(10, [...$result['refs'], ...$result['missing']]);
    }

    public function test_the_milestone_number_follows_the_order_on_the_page_with_and_without_a_project(): void
    {
        $second = Milestone::factory()->for($this->project)->create(['position' => $this->milestone->position + 1]);
        $other = Project::factory()->create();
        Milestone::factory()->for($other)->create();

        $withProject = $this->search('member', 'M2', $this->project->id);
        $this->assertSame(['m-'.$second->id], array_column($withProject['refs'], 'ref'));

        // Without a project the capital M is a number too: the second milestone of every project the person sees,
        // and not the milestone whose id is 2; the id is written m-<id>.
        $this->assertSame(['m-'.$second->id], array_column($this->search('member', 'M2')['refs'], 'ref'));
        $this->assertSame(['m-'.$this->milestone->id], array_column($this->search('member', 'm-'.$this->milestone->id)['refs'], 'ref'));
        $this->assertSame([], $this->search('member', 'M9')['refs']);

        // A project the person does not see gives nothing, like a number that is not there.
        $this->assertSame([], $this->search('stranger', 'M1', $this->project->id)['refs']);
        $this->assertSame(['M9'], $this->search('member', 'M9', $this->project->id)['missing']);
    }

    public function test_the_query_count_does_not_grow_with_the_number_of_hits(): void
    {
        $this->search('owner', 'k-'.$this->task->id);
        $tasks = Task::factory()->count(5)->for($this->todo)->create();

        DB::enableQueryLog();
        $this->search('owner', $tasks->map(fn (Task $task): string => 'k-'.$task->id)->implode(' '));
        $five = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], '"tasks"') || str_contains($q['query'], '`tasks`'))->count();
        DB::flushQueryLog();
        $this->search('owner', 'k-'.$tasks->first()->id);
        $one = collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], '"tasks"') || str_contains($q['query'], '`tasks`'))->count();

        $this->assertSame($one, $five);
        $this->assertSame(1, $five);
    }

    public function test_six_kinds_need_one_query_each_and_one_for_the_project_of_the_documents(): void
    {
        $idea = Idea::factory()->create(['user_id' => $this->users['owner']->id]);
        $document = Document::factory()->create(['project_id' => $this->project->id, 'owner_id' => $this->users['owner']->id]);
        $query = implode(' ', ['k'.$this->task->id, 't'.$this->todo->id, 'm-'.$this->milestone->id, 'p'.$this->project->id, 'i-'.$idea->id, 'd'.$document->id]);

        $this->search('owner', $query);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->search('owner', $query);
        $queries = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => preg_match('/from [`"](tasks|todos|milestones|projects|ideas|documents)[`"]/', $sql) === 1);

        // Six kinds, one query each; the documents load their project once more (the access rule reads it).
        $this->assertLessThanOrEqual(7, $queries->count(), $queries->implode("\n"));
    }
}
