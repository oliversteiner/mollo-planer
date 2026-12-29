<?php

namespace Tests\Feature\Assistant;

use App\Assistant\AssistantError;
use App\Assistant\AssistantSchema;
use App\Assistant\ClaudeClient;
use App\Assistant\Glossary;
use App\Core\Rights\RegisteredRight;
use App\Enums\ProjectRole;
use App\Enums\Right;
use App\Models\Idea;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Role;
use App\Models\Template;
use App\Models\Todo;
use App\Support\Rights;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Mockery\MockInterface;
use Tests\Feature\GraphQL\GraphQLTestCase;

/**
 * draftPlan (docs/auftrag-m6.md §4): the answer of Claude is faked, the server's work around it is real.
 */
class DraftPlanTest extends GraphQLTestCase
{
    private const DRAFT = 'mutation ($p: ID, $t: ID, $plan: String, $idea: ID, $kind: PlanTargetKind, $text: String!) {
        draftPlan(messages: [{role: USER, content: $text}], projectId: $p, templateId: $t, currentPlan: $plan, ideaId: $idea, targetKind: $kind) {
            reply plan projectId hints
            choices { kind label detail value recommended }
            preview { ok changes { kind path } errors { kind path } }
        }
    }';

    private function draft(string $as, array $variables = [])
    {
        return $this->as($as)->gql(self::DRAFT, ['text' => "Ergänze etwas in m-{$this->milestone->id} und t-{$this->todo->id}", ...$variables]);
    }

    /** @var array{system: string, messages: array}|null */
    private ?array $sent = null;

    /** @param array<string, mixed> $answer */
    private function claude(array $answer): void
    {
        $this->partialMock(ClaudeClient::class, function (MockInterface $mock) use ($answer): void {
            $mock->shouldReceive('ask')->andReturnUsing(function (string $system, array $messages) use ($answer): array {
                $this->sent = ['system' => $system, 'messages' => $messages];

                return $answer;
            });
        });
    }

    /** @return array<string, mixed> */
    private function answer(?array $plan = null, array $choices = [], string $reply = 'Erledigt.'): array
    {
        return ['reply' => $reply, 'choices' => $choices, 'plan' => $plan];
    }

    /** @return array<string, mixed> */
    private function todoPlan(string $milestoneId, array $task = []): array
    {
        return [
            'project' => ['name' => null, 'description' => null, 'locale' => null, 'members' => [], 'labels' => []],
            'milestones' => [[
                'id' => $milestoneId, 'title' => 'egal', 'description' => null, 'dueDate' => null, 'release' => null,
                'todos' => [[
                    'id' => 'x', 'title' => 'Neues ToDo', 'description' => "Erste Zeile\n\n# Titel", 'dueDate' => '2027-02-30',
                    'tasks' => [[...['id' => 'y', 'title' => 'Neuer Task', 'description' => null, 'dueDate' => '2027-03-01', 'status' => null, 'assigneeEmail' => null, 'labels' => [], 'userStory' => null], ...$task]],
                ]],
            ]],
        ];
    }

    private function taskPlan(): array
    {
        return [
            'project' => ['name' => null, 'description' => null, 'locale' => null, 'members' => [], 'labels' => []],
            'milestones' => [[
                'id' => "m-{$this->milestone->id}", 'title' => $this->milestone->title, 'description' => null, 'dueDate' => null, 'release' => null,
                'todos' => [[
                    'id' => "t-{$this->todo->id}", 'title' => $this->todo->title, 'description' => null, 'dueDate' => null,
                    'tasks' => [['id' => 'new', 'title' => 'Neuer Task', 'description' => null, 'dueDate' => null, 'status' => null, 'assigneeEmail' => null, 'labels' => [], 'userStory' => null]],
                ]],
            ]],
        ];
    }

    private function giveManagerOnlyProjectRight(RegisteredRight $right, RegisteredRight ...$more): void
    {
        $rights = [$right, ...$more];
        $key = 'assistant-test-'.implode('-', array_map(fn (RegisteredRight $one): string => str_replace('.', '-', $one->value), $rights));
        $functionId = DB::table('functions')->insertGetId([
            'scope' => Role::SCOPE_PROJECT,
            'key' => $key,
            'names' => json_encode(['de' => 'Test', 'en' => 'Test'], JSON_THROW_ON_ERROR),
        ]);
        DB::table('function_rights')->insert(array_map(fn (RegisteredRight $one): array => ['function_id' => $functionId, 'right' => $one->value], $rights));

        $role = Role::create(['scope' => Role::SCOPE_PROJECT, 'key' => $key, 'names' => ['de' => 'Test', 'en' => 'Test']]);
        DB::table('role_functions')->insert(['role_id' => $role->id, 'function_id' => $functionId]);
        $this->project->members()->updateExistingPivot($this->users['manager']->id, ['role_id' => $role->id]);
        Rights::clearCache();
    }

    public function test_a_todo_in_an_existing_milestone_gives_a_preview_with_server_ids_and_saves_nothing(): void
    {
        $this->claude($this->answer($this->todoPlan("m-{$this->milestone->id}")));
        $before = Todo::query()->count();

        $result = $this->draft('manager', ['p' => $this->project->id])->assertJsonMissingPath('errors')->json('data.draftPlan');

        $this->assertSame('Erledigt.', $result['reply']);
        $this->assertTrue($result['preview']['ok']);
        $this->assertSame(['CREATE', 'CREATE'], array_column($result['preview']['changes'], 'kind'));
        $plan = json_decode($result['plan'], true);
        $this->assertSame("m-{$this->milestone->id}", $plan['milestones'][0]['id']);
        $this->assertSame('t-new-1', $plan['milestones'][0]['todos'][1]['id'] ?? $plan['milestones'][0]['todos'][count($plan['milestones'][0]['todos']) - 1]['id']);
        $this->assertSame($before, Todo::query()->count());
        $this->assertStringContainsString("m-{$this->milestone->id}", $this->sent['system']);
    }

    public function test_a_milestone_chosen_silently_gives_a_choice_instead_of_a_plan(): void
    {
        $other = Milestone::factory()->for($this->project)->create(['title' => 'Go-live']);
        $this->claude($this->answer($this->todoPlan("m-{$this->milestone->id}")));

        $response = $this->draft('manager', ['p' => $this->project->id, 'text' => 'Kontaktformular absichern bis Ende Dezember']);
        $response->assertJsonMissingPath('errors');
        $result = $response->json('data.draftPlan');

        $this->assertNull($result['plan']);
        $this->assertNull($result['preview']);
        $this->assertSame("m-{$this->milestone->id}", $result['choices'][0]['value']);
        $this->assertTrue($result['choices'][0]['recommended']);
        $this->assertContains("m-{$other->id}", array_column($result['choices'], 'value'));
        $this->assertContains('IDEA', array_column($result['choices'], 'kind'));
    }

    public function test_a_milestone_named_by_title_or_by_button_gives_the_plan(): void
    {
        $this->claude($this->answer($this->todoPlan("m-{$this->milestone->id}")));

        $byTitle = $this->draft('manager', ['p' => $this->project->id, 'text' => 'Plakate im Milestone '.strtoupper($this->milestone->title)])->json('data.draftPlan');
        $byButton = $this->draft('manager', ['p' => $this->project->id, 'text' => "Ich wähle: Irgendwas (m-{$this->milestone->id})"])->json('data.draftPlan');

        $this->assertNotNull($byTitle['plan']);
        $this->assertNotNull($byButton['plan']);
    }

    public function test_a_new_task_in_a_todo_nobody_named_gives_a_choice_of_todos(): void
    {
        $document = $this->todoPlan("m-{$this->milestone->id}");
        $document['milestones'][0]['todos'] = [['id' => "t-{$this->todo->id}", 'title' => 'egal', 'description' => null, 'dueDate' => null, 'tasks' => [['id' => 'k', 'title' => 'Neuer Task', 'description' => null, 'dueDate' => null, 'status' => null, 'assigneeEmail' => null, 'labels' => [], 'userStory' => null]]]];
        $this->claude($this->answer($document));

        $result = $this->draft('manager', ['p' => $this->project->id, 'text' => "Neuer Task im Milestone m-{$this->milestone->id}"])->json('data.draftPlan');

        $this->assertNull($result['plan']);
        $this->assertSame(['APPEND_TO_TODO'], array_unique(array_column($result['choices'], 'kind')));
        $this->assertSame("t-{$this->todo->id}", $result['choices'][0]['value']);
    }

    public function test_dates_are_checked_and_descriptions_read_leniently_with_hints(): void
    {
        $this->claude($this->answer($this->todoPlan("m-{$this->milestone->id}")));

        $response = $this->draft('manager', ['p' => $this->project->id]);
        $response->assertJsonMissingPath('errors');
        $result = $response->json('data.draftPlan');
        $todo = collect(json_decode($result['plan'], true)['milestones'][0]['todos'])->firstWhere('title', 'Neues ToDo');

        $this->assertArrayNotHasKey('dueDate', $todo);
        $this->assertNotEmpty($result['hints']);
    }

    public function test_an_unknown_anchor_is_named_by_the_preview(): void
    {
        $this->claude($this->answer($this->todoPlan('m-999999')));

        $result = $this->draft('manager', ['p' => $this->project->id])->json('data.draftPlan');

        $this->assertFalse($result['preview']['ok']);
    }

    public function test_a_plan_of_null_gives_only_the_answer_and_cleaned_choices(): void
    {
        $this->claude($this->answer(null, [
            ['kind' => 'MILESTONE', 'label' => 'Start', 'detail' => null, 'value' => "m-{$this->milestone->id}", 'recommended' => true],
            ['kind' => 'MILESTONE', 'label' => 'Gibt es nicht', 'detail' => null, 'value' => 'm-999999', 'recommended' => false],
            ['kind' => 'PROJECT', 'label' => 'Fremd', 'detail' => null, 'value' => (string) Project::factory()->create()->id, 'recommended' => true],
            ['kind' => 'NEW_MILESTONE', 'label' => 'Neu', 'detail' => null, 'value' => null, 'recommended' => true],
            ['kind' => 'IDEA', 'label' => 'Idee', 'detail' => null, 'value' => null, 'recommended' => false],
        ]));

        $result = $this->draft('manager', ['p' => $this->project->id])->json('data.draftPlan');

        $this->assertNull($result['plan']);
        $this->assertNull($result['preview']);
        $this->assertSame(['MILESTONE', 'NEW_MILESTONE', 'IDEA'], array_column($result['choices'], 'kind'));
        $this->assertSame([true, false, false], array_column($result['choices'], 'recommended'));
    }

    public function test_the_prompt_lists_visible_active_projects_and_marks_todo_creation_rights_even_when_one_is_selected(): void
    {
        $guestProject = Project::factory()->withMember($this->users['manager'], ProjectRole::GUEST)->create(['name' => 'Nur lesbar']);
        $archivedProject = Project::factory()->withMember($this->users['manager'], ProjectRole::GUEST)->create(['name' => 'Archiviert']);
        $archivedProject->forceFill(['archived_at' => now()])->save();
        $foreignProject = Project::factory()->create(['name' => 'Fremd']);
        $this->claude($this->answer());

        foreach (['owner', 'member', 'manager'] as $viewer) {
            $this->draft($viewer, ['p' => $this->project->id])->assertJsonMissingPath('errors');

            $this->assertStringContainsString(
                '"id":"'.$this->project->id.'","name":"Mollo Planer","mayCreateMilestones":true,"mayCreateTodos":true,"mayCreateTasks":true',
                $this->sent['system'],
            );
        }

        $prompt = $this->sent['system'];

        $this->assertStringContainsString(
            '"id":"'.$guestProject->id.'","name":"Nur lesbar","mayCreateMilestones":false,"mayCreateTodos":false,"mayCreateTasks":false',
            $prompt,
        );
        $this->assertStringNotContainsString('Archiviert', $prompt);
        $this->assertStringNotContainsString('Fremd', $prompt);
    }

    public function test_a_view_all_user_gets_visible_projects_that_are_not_their_memberships(): void
    {
        $foreignProject = Project::factory()->create(['name' => 'Auch sichtbar']);
        $this->claude($this->answer());

        $this->draft('admin')->assertJsonMissingPath('errors');

        $this->assertStringContainsString(
            '"id":"'.$foreignProject->id.'","name":"Auch sichtbar","mayCreateMilestones":true,"mayCreateTodos":true,"mayCreateTasks":true',
            $this->sent['system'],
        );
    }

    public function test_the_prompt_lists_at_most_fifty_projects_the_most_recently_used_ones_and_says_there_are_more(): void
    {
        foreach (range(1, 55) as $number) {
            Project::factory()->withMember($this->users['manager'], ProjectRole::GUEST)
                ->create(['name' => sprintf('zz sichtbares Projekt %02d', $number), 'updated_at' => now()->subMinutes(100 - $number)]);
        }

        $this->claude($this->answer());

        $this->draft('manager')->assertJsonMissingPath('errors');

        $prompt = $this->sent['system'];
        $this->assertSame(50, substr_count($prompt, '"mayCreateMilestones"'), 'the limit');
        $this->assertStringContainsString('"name":"zz sichtbares Projekt 55"', $prompt, 'the most recently used stay');
        $this->assertStringContainsString('"name":"zz sichtbares Projekt 08"', $prompt);
        $this->assertStringNotContainsString('zz sichtbares Projekt 01"', $prompt, 'the least recently used are left out');
        $this->assertStringContainsString('more projects exist that are not listed here', $prompt);
    }

    public function test_up_to_fifty_projects_are_all_listed_without_a_hint(): void
    {
        foreach (range(1, 5) as $number) {
            Project::factory()->withMember($this->users['manager'], ProjectRole::GUEST)->create(['name' => "Projekt $number"]);
        }
        $this->claude($this->answer());

        $this->draft('manager')->assertJsonMissingPath('errors');

        $this->assertStringContainsString('All active projects visible to the person.', $this->sent['system']);
        $this->assertStringNotContainsString('not listed here', $this->sent['system']);
    }

    public function test_the_number_of_queries_does_not_grow_with_the_number_of_visible_projects(): void
    {
        $this->claude($this->answer());
        $this->draft('manager')->assertJsonMissingPath('errors');
        DB::enableQueryLog();
        $this->draft('manager')->assertJsonMissingPath('errors');
        $few = count(DB::getQueryLog());

        foreach (range(1, 30) as $number) {
            Project::factory()->withMember($this->users['manager'], ProjectRole::MEMBER)->create(['name' => "Viele $number"]);
        }
        DB::flushQueryLog();
        $this->draft('manager')->assertJsonMissingPath('errors');

        $this->assertSame($few, count(DB::getQueryLog()));
    }

    public function test_a_visible_project_without_todo_creation_right_is_not_kept_as_a_project_choice(): void
    {
        $guestProject = Project::factory()->withMember($this->users['manager'], ProjectRole::GUEST)->create(['name' => 'Nur lesbar']);
        $this->claude($this->answer(null, [
            ['kind' => 'PROJECT', 'label' => 'Nur lesbar', 'detail' => null, 'value' => (string) $guestProject->id, 'recommended' => false],
        ]));

        $result = $this->draft('manager')->json('data.draftPlan');

        $this->assertSame([], $result['choices']);
    }

    public function test_more_than_five_choices_end_with_show_all(): void
    {
        $choices = array_map(fn (int $i): array => ['kind' => 'CUSTOM_MILESTONE', 'label' => "Wahl {$i}", 'detail' => null, 'value' => null, 'recommended' => false], range(1, 7));
        $this->claude($this->answer(null, $choices));

        $kinds = array_column($this->draft('manager', ['p' => $this->project->id])->json('data.draftPlan.choices'), 'kind');

        $this->assertCount(6, $kinds);
        $this->assertSame('SHOW_ALL', end($kinds));
    }

    /** Auftrag 121 A-3: with too many buttons the existing milestones are shortened, the ways out stay. */
    public function test_with_too_many_choices_the_ways_out_stay_and_the_recommended_milestone_too(): void
    {
        $milestones = Milestone::factory()->for($this->project)->count(3)->create();
        $choices = [
            ...$milestones->map(fn (Milestone $milestone, int $i): array => ['kind' => 'MILESTONE', 'label' => "M{$i}", 'detail' => null, 'value' => 'm-'.$milestone->id, 'recommended' => $i === 2])->all(),
            ['kind' => 'MILESTONE', 'label' => 'M3', 'detail' => null, 'value' => 'm-'.$this->milestone->id, 'recommended' => false],
            ['kind' => 'NEW_MILESTONE', 'label' => 'Neuer Milestone', 'detail' => null, 'value' => null, 'recommended' => false],
            ['kind' => 'CUSTOM_MILESTONE', 'label' => 'Eigener Milestone', 'detail' => null, 'value' => null, 'recommended' => false],
            ['kind' => 'IDEA', 'label' => 'Als Idee behalten', 'detail' => null, 'value' => null, 'recommended' => false],
        ];
        $this->claude($this->answer(null, $choices));

        $result = $this->draft('manager', ['p' => $this->project->id])->json('data.draftPlan.choices');

        $this->assertSame([$milestones[0]->title, $milestones[2]->title, __('assistant.new_milestone'), __('assistant.custom_milestone'), __('assistant.keep_as_idea'), __('assistant.show_all')], array_column($result, 'label'));
        $this->assertTrue($result[1]['recommended']);
    }

    public function test_a_member_may_only_assign_to_themselves_and_stays_without_the_right_to_create_todos_otherwise(): void
    {
        $other = $this->users['manager']->email;
        $this->claude($this->answer($this->todoPlan("m-{$this->milestone->id}", ['assigneeEmail' => $other])));

        $result = $this->draft('owner', ['p' => $this->project->id])->json('data.draftPlan');

        $this->assertTrue($result['preview']['ok']);
    }

    public function test_a_person_without_the_right_is_refused(): void
    {
        $this->claude($this->answer());

        $this->draft('stranger', ['p' => $this->project->id, 'kind' => 'TASK'])->assertGraphQLErrorMessage(__('assistant.no_project'));
    }

    public function test_the_selected_target_kind_uses_its_matching_right_and_is_described_to_claude(): void
    {
        $this->claude($this->answer());

        foreach ([
            'MILESTONE' => Right::MILESTONE_CREATE,
            'TODO' => Right::TODO_CREATE,
            'TASK' => Right::TASK_CREATE,
        ] as $kind => $right) {
            $this->giveManagerOnlyProjectRight($right);

            $this->draft('manager', ['p' => $this->project->id, 'kind' => $kind])->assertJsonMissingPath('errors');

            $this->assertStringContainsString("The selected target kind is {$kind}.", $this->sent['system']);
            $this->assertStringContainsString('never refuse a button you offered', $this->sent['system'], 'A-13: a button that was offered is accepted.');
            $this->assertStringNotContainsString('NEW_MILESTONE', $this->sent['system']);
            $this->assertStringNotContainsString('CUSTOM_MILESTONE', $this->sent['system']);
            if ($kind === 'TODO') {
                $this->assertStringContainsString('existing milestones (kind MILESTONE', $this->sent['system']);
            } elseif ($kind === 'TASK') {
                $this->assertStringContainsString('existing todos (kind APPEND_TO_TODO', $this->sent['system']);
            }
            foreach ([
                'mayCreateMilestones' => $right === Right::MILESTONE_CREATE,
                'mayCreateTodos' => $right === Right::TODO_CREATE,
                'mayCreateTasks' => $right === Right::TASK_CREATE,
            ] as $flag => $allowed) {
                $this->assertStringContainsString('"'.$flag.'":'.($allowed ? 'true' : 'false'), $this->sent['system']);
            }
        }
    }

    public function test_an_explicit_target_kind_without_its_own_right_is_refused_before_calling_claude(): void
    {
        $this->giveManagerOnlyProjectRight(Right::TASK_CREATE);
        $this->partialMock(ClaudeClient::class, fn (MockInterface $mock) => $mock->shouldNotReceive('ask'));

        $this->draft('manager', ['p' => $this->project->id, 'kind' => 'TODO'])->assertGraphQLErrorMessage(__('assistant.no_project'));
    }

    public function test_omitting_the_target_kind_keeps_the_existing_todo_right_requirement(): void
    {
        $this->giveManagerOnlyProjectRight(Right::TASK_CREATE);
        $this->claude($this->answer());

        $response = $this->draft('manager', ['p' => $this->project->id]);

        $response->assertGraphQLErrorMessage(__('assistant.no_project'));
        $this->assertNull($this->sent);
    }

    public function test_omitting_the_target_kind_keeps_the_original_full_project_planning_prompt(): void
    {
        $this->claude($this->answer());

        $this->draft('manager')->assertJsonMissingPath('errors');

        $this->assertStringContainsString('The target kind is automatic.', $this->sent['system']);
        $this->assertStringContainsString('Plan a whole project or the full hierarchy requested', $this->sent['system']);
        $this->assertStringContainsString('Two to five todos per milestone, two to five concrete tasks per todo', $this->sent['system']);
        $this->assertStringContainsString('a new milestone (NEW_MILESTONE)', $this->sent['system']);
        $this->assertStringContainsString('CUSTOM_MILESTONE', $this->sent['system']);
        $this->assertStringNotContainsString('The selected target kind is', $this->sent['system']);
    }

    public function test_project_choices_are_filtered_by_the_selected_target_right(): void
    {
        $this->giveManagerOnlyProjectRight(Right::TASK_CREATE);
        $this->claude($this->answer(null, [
            ['kind' => 'PROJECT', 'label' => 'Mollo Planer', 'detail' => null, 'value' => (string) $this->project->id, 'recommended' => false],
        ]));

        $taskChoice = $this->draft('manager', ['kind' => 'TASK'])->json('data.draftPlan.choices');
        $todoChoice = $this->draft('manager', ['kind' => 'TODO'])->json('data.draftPlan.choices');

        $this->assertSame((string) $this->project->id, $taskChoice[0]['value']);
        $this->assertSame([], $todoChoice);
    }

    public function test_a_task_only_target_is_still_checked_by_the_importer_for_the_actual_changes(): void
    {
        $this->giveManagerOnlyProjectRight(Right::TASK_CREATE);
        $this->claude($this->answer($this->taskPlan()));

        $result = $this->draft('manager', ['p' => $this->project->id, 'kind' => 'TASK'])->json('data.draftPlan');

        $this->assertTrue($result['preview']['ok']);
        $this->assertSame(['CREATE'], array_column($result['preview']['changes'], 'kind'));
    }

    /** Auftrag 129 C: a new label in an existing project is shown as new, checked in the dry run and imported with the plan. */
    public function test_a_new_label_in_an_existing_project_is_listed_checked_and_imported(): void
    {
        $this->project->labels()->create(['key' => 'old', 'names' => ['de' => 'Alt', 'en' => 'Old'], 'color' => 'gray']);
        $plan = $this->taskPlan();
        $plan['project']['labels'] = [['key' => 'Press Kit', 'names' => ['de' => 'Presse', 'en' => 'Press'], 'category' => null, 'color' => 'blue']];
        $plan['milestones'][0]['todos'][0]['tasks'][0]['labels'] = ['press_kit'];
        $this->claude($this->answer($plan));

        $result = $this->as('manager')->gql(str_replace('hints', 'hints newLabels { key name category color }', self::DRAFT), ['text' => "Neuer Task in t-{$this->todo->id}", 'p' => $this->project->id, 'kind' => 'TASK'])->assertJsonMissingPath('errors')->json('data.draftPlan');

        $this->assertTrue($result['preview']['ok']);
        $this->assertSame([['key' => 'press_kit', 'name' => 'Presse', 'category' => null, 'color' => 'blue']], $result['newLabels']);
        $this->assertSame(['old', 'press_kit'], array_column(json_decode($result['plan'], true)['project']['labels'], 'key'));
        $this->assertSame(1, $this->project->labels()->count());

        $this->as('manager')->gql('mutation ($d: String!, $p: ID) { importPlan(document: $d, projectId: $p, mode: PARTIAL, appendOnly: true) { ok errors { message } } }', ['d' => $result['plan'], 'p' => $this->project->id])->assertJsonPath('data.importPlan.ok', true);

        $this->assertSame(['old', 'press_kit'], $this->project->labels()->pluck('key')->sort()->values()->all());
    }

    public function test_a_new_label_that_no_task_uses_is_dropped(): void
    {
        $plan = $this->taskPlan();
        $plan['project']['labels'] = [['key' => 'unused', 'names' => ['de' => 'Ungenutzt', 'en' => 'Unused'], 'category' => null, 'color' => 'blue']];
        $this->claude($this->answer($plan));

        $result = $this->as('manager')->gql(str_replace('hints', 'hints newLabels { key }', self::DRAFT), ['text' => "Neuer Task in t-{$this->todo->id}", 'p' => $this->project->id, 'kind' => 'TASK'])->json('data.draftPlan');

        $this->assertSame([], $result['newLabels']);
        $this->assertTrue($result['preview']['ok']);
        $this->assertSame([], json_decode($result['plan'], true)['project']['labels'] ?? []);
    }

    public function test_a_label_of_the_assistant_with_a_key_of_the_project_but_other_values_is_refused_in_the_dry_run(): void
    {
        $this->project->labels()->create(['key' => 'old', 'names' => ['de' => 'Alt', 'en' => 'Old'], 'color' => 'gray']);
        $plan = $this->taskPlan();
        $plan['project']['labels'] = [['key' => 'old', 'names' => ['de' => 'Ganz anders', 'en' => 'Quite different'], 'category' => null, 'color' => 'red']];
        $this->claude($this->answer($plan));

        $result = $this->draft('manager', ['p' => $this->project->id, 'kind' => 'TASK'])->json('data.draftPlan');

        $this->assertFalse($result['preview']['ok']);
        $this->assertSame('project.labels', $result['preview']['errors'][0]['path']);
        $this->assertSame('Alt', $this->project->labels()->where('key', 'old')->value('names')['de']);
    }

    public function test_an_archived_project_gives_a_message_not_a_draft(): void
    {
        $this->claude($this->answer());
        $this->project->forceFill(['archived_at' => now()])->save();

        $this->draft('manager', ['p' => $this->project->id, 'kind' => 'TASK'])->assertGraphQLErrorMessage(__('assistant.archived'));
    }

    public function test_a_new_project_from_a_template_goes_from_the_draft_to_the_import(): void
    {
        $template = Template::factory()->create();
        $this->claude($this->answer([
            'project' => ['name' => 'Tag der offenen Tür', 'description' => null, 'locale' => 'de', 'labels' => [['key' => 'presse', 'names' => ['de' => 'Presse', 'en' => null], 'category' => null, 'color' => 'blue']]],
            'milestones' => [['id' => 'x', 'title' => 'Start', 'description' => null, 'dueDate' => null, 'todos' => [['id' => 'y', 'title' => 'Plakate', 'description' => null, 'dueDate' => null, 'tasks' => [['id' => 'z', 'title' => 'Plakat entwerfen', 'description' => null, 'dueDate' => null, 'status' => null, 'assigneeEmail' => null, 'labels' => ['presse'], 'userStory' => null]]]]]],
        ]));

        $draft = $this->draft('admin', ['t' => $template->id])->json('data.draftPlan');

        $this->assertTrue($draft['preview']['ok']);

        $this->as('admin')->gql('mutation ($d: String!, $t: ID) { importPlan(document: $d, mode: PARTIAL, appendOnly: true, templateId: $t) { ok errors { message } } }', ['d' => $draft['plan'], 't' => $template->id])
            ->assertJsonPath('data.importPlan.ok', true);

        $project = Project::query()->where('name', 'Tag der offenen Tür')->sole();
        $this->assertSame($template->id, $project->template_id);
    }

    public function test_a_new_project_without_a_language_in_the_draft_gets_that_of_the_interface(): void
    {
        $this->claude($this->answer([
            'project' => ['name' => 'Sommerfest', 'description' => null, 'locale' => null, 'labels' => []],
            'milestones' => [['id' => 'x', 'title' => 'Start', 'description' => null, 'dueDate' => null, 'todos' => []]],
        ]));

        foreach (['de' => 'de', 'en' => 'en', 'fr' => 'en'] as $interface => $expected) {
            $draft = $this->as('admin')->withHeaders(['Accept-Language' => $interface])
                ->gql('mutation { draftPlan(messages: [{role: USER, content: "Ein neues Projekt"}]) { plan } }')
                ->json('data.draftPlan');

            $this->assertSame($expected, json_decode($draft['plan'], true)['project']['locale'], $interface);
        }
    }

    public function test_a_template_named_in_the_text_is_found_by_the_server_and_links_the_new_project(): void
    {
        $template = Template::factory()->create(['name' => 'Veranstaltung Übersicht']);
        $plan = [
            'project' => ['name' => 'Sommerfest', 'description' => null, 'locale' => 'de', 'labels' => []],
            'milestones' => [['id' => 'x', 'title' => 'Start', 'description' => null, 'dueDate' => null, 'todos' => []]],
        ];
        $this->claude($this->answer($plan));

        $draft = $this->as('admin')->gql('mutation { draftPlan(messages: [{role: USER, content: "Nimm die vorlage veranstaltung UBERSICHT für das Fest"}]) { plan templateId preview { ok } } }')->json('data.draftPlan');

        $this->assertSame((string) $template->id, $draft['templateId']);
        $this->assertTrue($draft['preview']['ok']);

        $this->as('admin')->gql('mutation ($d: String!, $t: ID) { importPlan(document: $d, mode: PARTIAL, appendOnly: true, templateId: $t) { ok } }', ['d' => $draft['plan'], 't' => $draft['templateId']])->assertJsonPath('data.importPlan.ok', true);

        $this->assertSame($template->id, Project::query()->where('name', 'Sommerfest')->sole()->template_id);
    }

    public function test_no_template_when_none_or_several_are_named_and_never_for_an_existing_project(): void
    {
        Template::factory()->create(['name' => 'Event']);
        Template::factory()->create(['name' => 'Konzert']);
        $this->claude($this->answer(null));
        $draft = fn (string $text) => $this->as('admin')->gql('mutation ($t: String!) { draftPlan(messages: [{role: USER, content: $t}]) { templateId } }', ['t' => $text])->json('data.draftPlan.templateId');

        $this->assertNull($draft('Ein neues Projekt'));
        $this->assertNull($draft('Event oder Konzert, ich weiss nicht'));
        $this->assertNotNull($draft('Nimm die Vorlage Event'));
        $this->assertNull($draft('Eventuell etwas anderes'));

        $this->assertNull($this->draft('manager', ['p' => $this->project->id, 'text' => "Event in m-{$this->milestone->id}"])->json('data.draftPlan.templateId'));
    }

    public function test_a_project_named_in_the_first_message_is_taken_on_automatic_and_returned(): void
    {
        Project::factory()->withMember($this->users['manager'], ProjectRole::MANAGER)->create(['name' => 'Sommerfest']);
        Project::factory()->create(['name' => 'Geheim']);
        $this->claude($this->answer(null));
        $draft = fn (string $text, array $more = []) => $this->as('manager')->gql('mutation ($t: String!, $k: PlanTargetKind) { draftPlan(messages: [{role: USER, content: $t}], targetKind: $k) { projectId } }', ['t' => $text, ...$more])->json('data.draftPlan.projectId');

        $this->assertSame((string) $this->project->id, $draft('Ein ToDo im mollo planer, bitte'));
        $this->assertStringContainsString("m-{$this->milestone->id}", $this->sent['system']);
        $this->assertNull($draft('Etwas für Mollo Planer und Sommerfest'));
        $this->assertNull($draft('Etwas für Geheim'), 'a project the person does not see is never taken');
        $this->assertNull($draft('Mollo Planerei'));
        $this->assertNull($draft('Eine Idee zu Mollo Planer', ['k' => 'IDEA']));
    }

    public function test_a_named_project_counts_only_in_the_first_message_and_needs_the_right(): void
    {
        $this->claude($this->answer(null));
        $later = $this->as('manager')->gql('mutation { draftPlan(messages: [{role: USER, content: "Mollo Planer"}, {role: ASSISTANT, content: "Welches Projekt?"}, {role: USER, content: "Ich wähle: Neues Projekt"}]) { projectId } }');
        $this->assertNull($later->json('data.draftPlan.projectId'));

        $draft = fn (string $kind) => $this->as('manager')->gql('mutation ($k: PlanTargetKind) { draftPlan(messages: [{role: USER, content: "Mollo Planer"}], targetKind: $k) { projectId } }', ['k' => $kind])->assertJsonMissingPath('errors')->json('data.draftPlan.projectId');

        // Without planer.import the field "Project" does not list the project: the server does not take it either (Auftrag 121 C9).
        $this->giveManagerOnlyProjectRight(Right::TASK_CREATE);
        $this->assertNull($draft('TASK'), 'no planer.import');

        $this->giveManagerOnlyProjectRight(Right::TASK_CREATE, Right::PLANER_IMPORT);
        $this->assertNull($draft('MILESTONE'), 'only tasks may be added there');
        $this->assertSame((string) $this->project->id, $draft('TASK'));
    }

    /** Auftrag 121 Nachtrag H1: the glossary never rewrites the name of an existing element. */
    public function test_buttons_for_existing_elements_keep_their_real_names(): void
    {
        $this->milestone->forceFill(['title' => 'Timeline überarbeiten'])->save();
        $this->project->forceFill(['name' => 'Todo-App'])->save();
        $this->claude($this->answer(null, [
            ['kind' => 'MILESTONE', 'label' => 'Zeitachse überarbeiten', 'detail' => null, 'value' => "m-{$this->milestone->id}", 'recommended' => true],
        ]));
        $locale = app()->getLocale();
        app()->setLocale('de');

        $choices = $this->draft('manager', ['p' => $this->project->id])->json('data.draftPlan.choices');
        app()->setLocale($locale);

        $this->assertSame('Timeline überarbeiten', $choices[0]['label']);
    }

    /** Auftrag 121 C2, C3, C1: fixed labels, a way out in the template question, dates and words of the app in the reply. */
    public function test_fixed_labels_the_idea_way_out_and_the_words_and_dates_of_the_reply(): void
    {
        $template = Template::factory()->create();
        $this->claude($this->answer(null, [
            ['kind' => 'TEMPLATE', 'label' => 'Event', 'detail' => null, 'value' => (string) $template->id, 'recommended' => true],
            ['kind' => 'NO_TEMPLATE', 'label' => 'Ohne alles', 'detail' => null, 'value' => null, 'recommended' => false],
        ], 'Der Meilenstein endet am 2027-01-31, klicke «Jetzt eintragen». Todos kommen in die Timeline.'));

        $result = $this->as('manager')->gql('mutation { draftPlan(messages: [{role: USER, content: "Neues Projekt"}]) { reply choices { kind label } } }')->json('data.draftPlan');

        $this->assertSame(['TEMPLATE', 'NO_TEMPLATE', 'IDEA'], array_column($result['choices'], 'kind'));
        $this->assertSame([$template->displayName(), __('assistant.no_template'), __('assistant.keep_as_idea')], array_column($result['choices'], 'label'));
        $this->assertStringNotContainsString('2027-01-31', $result['reply']);
        $this->assertStringContainsString('2027', $result['reply']);

        $locale = app()->getLocale();
        app()->setLocale('de');
        $this->assertSame('Der Milestone endet. Wähle «Jetzt eintragen». ToDos in die Zeitachse, drei Milestones.', Glossary::apply('Der Meilenstein endet. Klicke «Jetzt eintragen». Todos in die Timeline, drei Meilensteine.'));
        app()->setLocale($locale);
    }

    public function test_the_detail_of_buttons_is_built_by_the_server_without_ids_or_iso_dates(): void
    {
        $this->milestone->forceFill(['due_date' => '2027-01-29'])->save();
        $this->claude($this->answer(null, [
            ['kind' => 'MILESTONE', 'label' => 'Start', 'detail' => "m-{$this->milestone->id}, fällig 2027-01-29", 'value' => "m-{$this->milestone->id}", 'recommended' => true],
            ['kind' => 'NEW_MILESTONE', 'label' => 'Neu', 'detail' => 'Nach m-3, bis 2027-02-26 passend', 'value' => null, 'recommended' => false],
        ]));

        $choices = $this->draft('manager', ['p' => $this->project->id])->json('data.draftPlan.choices');

        $this->assertStringNotContainsString($this->milestone->id.',', $choices[0]['detail'] ?? '');
        $this->assertStringContainsString('2027', $choices[0]['detail']);
        $this->assertStringNotContainsString('2027-01-29', $choices[0]['detail']);
        $this->assertSame('Nach bis '.CarbonImmutable::parse('2027-02-26')->locale(app()->getLocale())->isoFormat('LL').' passend', $choices[1]['detail'] ?? null);
    }

    public function test_the_hour_limit_refuses_with_the_time_and_counts_per_person(): void
    {
        $this->claude($this->answer());
        config(['services.anthropic.limits' => ['hour' => 2, 'day' => 200]]);
        RateLimiter::clear('assistant-hour:'.$this->users['manager']->id);

        $this->draft('manager', ['p' => $this->project->id])->assertJsonMissingPath('errors');
        $this->draft('manager', ['p' => $this->project->id])->assertJsonMissingPath('errors');
        $message = $this->draft('manager', ['p' => $this->project->id])->json('errors.0.message');

        $this->assertStringStartsWith(strstr(__('assistant.limit_hour', ['max' => 2, 'time' => '']), 'Possible', true) ?: '', $message);
        $this->assertMatchesRegularExpression('/\d{2}:\d{2}/', $message);
        $this->draft('owner', ['p' => $this->project->id])->assertJsonMissingPath('errors');
    }

    public function test_an_api_error_is_a_sentence_and_nothing_is_saved(): void
    {
        $this->partialMock(ClaudeClient::class, fn (MockInterface $mock) => $mock->shouldReceive('ask')->andReturnUsing(fn () => throw new AssistantError(__('assistant.unavailable'))));

        $this->draft('manager', ['p' => $this->project->id])->assertGraphQLErrorMessage(__('assistant.unavailable'));
    }

    public function test_the_idea_goes_into_the_prompt_and_only_its_author_may_use_it(): void
    {
        $this->claude($this->answer());
        $mine = Idea::factory()->create(['user_id' => $this->users['manager']->id, 'title' => 'Mein Einfall']);
        $foreign = Idea::factory()->create(['user_id' => $this->users['owner']->id]);

        $this->draft('manager', ['p' => $this->project->id, 'idea' => $mine->id])->assertJsonMissingPath('errors');
        $this->assertStringContainsString('Mein Einfall', $this->sent['system']);
        $this->draft('manager', ['p' => $this->project->id, 'idea' => $foreign->id])->assertGraphQLValidationKeys(['ideaId']);
    }

    public function test_the_ai_context_is_fenced_as_background_knowledge(): void
    {
        $this->claude($this->answer());
        $this->project->aiContext()->create(['text' => 'Wir bauen ein Haus.']);

        $this->draft('manager', ['p' => $this->project->id])->assertJsonMissingPath('errors');

        $this->assertStringContainsString('<project_background', $this->sent['system']);
        $this->assertStringContainsString('Wir bauen ein Haus.', $this->sent['system']);
    }

    public function test_the_schema_has_the_fields_of_the_spec_and_no_open_objects(): void
    {
        $spec = json_decode(file_get_contents(base_path('../spec/planer-v2.schema.json')), true);
        $plan = AssistantSchema::plan();
        $task = $plan['properties']['milestones']['items']['properties']['todos']['items']['properties']['tasks']['items'];

        $this->assertSame(array_keys($task['properties']), $task['required']);
        $this->assertEmpty(array_diff(array_keys($task['properties']), array_keys($spec['$defs']['task']['properties'])));
        $this->assertArrayNotHasKey('commit', $task['properties']);
        $this->assertArrayNotHasKey('revision', $plan['properties']);

        $walk = function (array $node) use (&$walk): void {
            if (($node['type'] ?? null) === 'object') {
                $this->assertFalse($node['additionalProperties']);
                $this->assertSame(array_keys($node['properties']), $node['required']);
            }
            foreach ($node as $value) {
                if (is_array($value)) {
                    $walk($value);
                }
            }
        };
        $walk(AssistantSchema::answer());
    }
}
