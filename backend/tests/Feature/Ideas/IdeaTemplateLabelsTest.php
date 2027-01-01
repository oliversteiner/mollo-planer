<?php

namespace Tests\Feature\Ideas;

use App\Enums\IdeaKind;
use App\Enums\IdeaState;
use App\Models\Idea;
use App\Models\Label;
use App\Models\Project;
use App\Models\Task;
use App\Models\Template;
use App\Models\User;
use App\Planer\TemplateContent;
use Illuminate\Testing\TestResponse;
use Tests\Feature\GraphQL\GraphQLTestCase;

/**
 * Adopting a proposal for a new project with the labels of a template (Auftrag 147): only when the draft has none.
 */
class IdeaTemplateLabelsTest extends GraphQLTestCase
{
    private const ADOPT = 'mutation ($id: ID!, $project: ID, $template: ID, $dry: Boolean) { adoptIdea(id: $id, projectId: $project, templateId: $template, dryRun: $dry) { ok projectId errors { path message } warnings { path email message } changes { kind path fields } } }';

    /**
     * @param  list<array<string, mixed>>|null  $labels  The labels of the draft, null: the draft does not mention them
     * @param  list<string>  $taskLabels
     */
    private function idea(?array $labels = null, array $taskLabels = [], ?string $locale = 'de', IdeaKind $kind = IdeaKind::PROJECT): Idea
    {
        $project = ['name' => 'Archiv', 'members' => [], ...($locale === null ? [] : ['locale' => $locale]), ...($labels === null ? [] : ['labels' => $labels])];

        return Idea::factory()->create([
            'user_id' => User::factory()->agent()->create()->id,
            'addressed_to_user_id' => $this->users['projektleitung']->id,
            'kind' => $kind,
            'project_id' => $kind === IdeaKind::PLAN ? $this->project->id : null,
            'draft' => json_encode([
                'format' => 'planer-v2', 'revision' => 0, 'excerpt' => true,
                'project' => $project,
                'milestones' => [['id' => 'm-new-1', 'title' => 'Start', 'todos' => [['id' => 't-new-1', 'title' => 'Arbeit', 'tasks' => [
                    ['id' => 'k-new-1', 'title' => 'Erste Aufgabe', 'status' => 'open', 'labels' => $taskLabels],
                ]]]]],
            ], JSON_THROW_ON_ERROR),
        ]);
    }

    /** @param  list<array<string, mixed>>|null  $labels */
    private function template(?array $labels = null): Template
    {
        return Template::factory()->create(['name' => 'Werkstatt', 'content' => TemplateContent::blank('Werkstatt', null, 'de', $labels ?? [
            ['key' => 'feature', 'names' => ['de' => 'Funktion', 'en' => 'Feature'], 'category' => 'Art', 'color' => 'blue'],
            ['key' => 'bug', 'names' => ['de' => 'Fehler'], 'category' => null, 'color' => 'red'],
            ['key' => 'raw', 'names' => [], 'category' => null, 'color' => 'gray'],
        ])]);
    }

    /** @param  array<string, mixed>  $variables */
    private function adopt(Idea $idea, array $variables): TestResponse
    {
        return $this->as('projektleitung')->gql(self::ADOPT, ['id' => $idea->id, ...$variables]);
    }

    public function test_the_new_project_gets_the_labels_of_the_template_and_tasks_with_their_keys_go_in(): void
    {
        $idea = $this->idea(taskLabels: ['bug']);
        $template = $this->template();

        // Without the template the key of the task is unknown.
        $this->adopt($idea, ['dry' => true])->assertJsonPath('data.adoptIdea.ok', false);

        $projectId = $this->adopt($idea, ['template' => $template->id])
            ->assertJsonPath('data.adoptIdea.ok', true)
            ->assertJsonPath('data.adoptIdea.warnings', [])
            ->json('data.adoptIdea.projectId');

        $project = Project::query()->findOrFail($projectId);
        $this->assertSame(['feature', 'bug', 'raw'], $project->labels()->orderBy('position')->pluck('key')->all());
        $this->assertSame('Art', $project->labels()->where('key', 'feature')->value('category'));
        $this->assertSame([], (array) $project->labels()->where('key', 'raw')->first()->names);
        $this->assertSame(['bug'], Task::query()->where('project_id', $projectId)->sole()->labels->pluck('key')->all());
        // Only the labels: no outline, and the project comes from the idea, not from the template.
        $this->assertNull($project->template_id);
        $this->assertSame(1, $project->milestones()->count());
    }

    public function test_an_empty_list_of_labels_counts_as_none(): void
    {
        $this->adopt($this->idea(labels: []), ['template' => $this->template()->id, 'dry' => true])
            ->assertJsonPath('data.adoptIdea.ok', true)
            ->assertJsonPath('data.adoptIdea.warnings', [])
            ->assertJsonFragment(['path' => 'project.labels', 'fields' => ['labels']]);
    }

    public function test_the_preview_shows_the_labels_and_writes_nothing(): void
    {
        $idea = $this->idea();
        $before = [Project::query()->count(), Label::query()->count()];

        $this->adopt($idea, ['template' => $this->template()->id, 'dry' => true])
            ->assertJsonPath('data.adoptIdea.ok', true)
            ->assertJsonPath('data.adoptIdea.projectId', null)
            ->assertJsonFragment(['path' => 'project.labels', 'fields' => ['labels']]);

        $this->assertSame($before, [Project::query()->count(), Label::query()->count()]);
        $this->assertSame(IdeaState::OPEN, $idea->fresh()->status);
    }

    public function test_labels_of_the_draft_win_and_a_warning_says_so(): void
    {
        $idea = $this->idea(labels: [['key' => 'own', 'names' => ['de' => 'Eigenes'], 'color' => 'green']]);
        $template = $this->template();
        $warnings = [['path' => 'project.labels', 'email' => null, 'message' => __('ideas.proposal.template_unused', ['template' => 'Werkstatt'], 'en')]];

        $this->adopt($idea, ['template' => $template->id, 'dry' => true])
            ->assertJsonPath('data.adoptIdea.ok', true)
            ->assertJsonPath('data.adoptIdea.warnings', $warnings);

        $projectId = $this->adopt($idea, ['template' => $template->id])
            ->assertJsonPath('data.adoptIdea.ok', true)
            ->assertJsonPath('data.adoptIdea.warnings', $warnings)
            ->json('data.adoptIdea.projectId');

        $this->assertSame(['own'], Label::query()->where('project_id', $projectId)->pluck('key')->all());
    }

    public function test_a_label_gets_its_name_in_the_language_of_the_project_not_of_the_person(): void
    {
        $this->users['projektleitung']->forceFill(['locale' => 'de'])->save();

        $projectId = $this->adopt($this->idea(locale: 'en'), ['template' => $this->template()->id])->json('data.adoptIdea.projectId');

        // «Fehler» exists only in German: the English project gets it as its English name too.
        $this->assertSame('Fehler', Label::query()->where('project_id', $projectId)->where('key', 'bug')->sole()->names['en'] ?? null);
        $this->assertSame('Feature', Label::query()->where('project_id', $projectId)->where('key', 'feature')->sole()->names['en']);
    }

    public function test_without_a_language_in_the_draft_the_language_of_the_account_counts(): void
    {
        $this->users['projektleitung']->forceFill(['locale' => 'en'])->save();

        $projectId = $this->adopt($this->idea(locale: null), ['template' => $this->template()->id])->json('data.adoptIdea.projectId');

        $this->assertSame('en', Project::query()->findOrFail($projectId)->locale->value);
        $this->assertSame('Fehler', Label::query()->where('project_id', $projectId)->where('key', 'bug')->sole()->names['en'] ?? null);
    }

    public function test_a_template_is_refused_for_an_existing_project(): void
    {
        $template = $this->template();
        $own = Project::factory()->withMember($this->users['projektleitung'])->create();

        $this->adopt($this->idea(), ['project' => $own->id, 'template' => $template->id])
            ->assertJsonPath('errors.0.extensions.validation.templateId.0', __('ideas.proposal.template_new_project'));
        $this->adopt($this->idea(kind: IdeaKind::PLAN), ['template' => $template->id])
            ->assertJsonPath('errors.0.extensions.validation.templateId.0', __('ideas.proposal.template_new_project'));

        $this->assertSame(0, $own->labels()->count());
    }

    public function test_an_unknown_template_creates_nothing(): void
    {
        $idea = $this->idea();
        $projects = Project::query()->count();

        $this->assertNotEmpty($this->adopt($idea, ['template' => 999999])->json('errors'));

        $this->assertSame($projects, Project::query()->count());
        $this->assertSame(IdeaState::OPEN, $idea->fresh()->status);
    }

    public function test_more_labels_than_a_project_may_have_create_no_project(): void
    {
        $idea = $this->idea();
        $projects = Project::query()->count();
        $template = $this->template(array_map(fn (int $number): array => ['key' => "label-{$number}", 'names' => ['de' => "Label {$number}"], 'category' => null, 'color' => 'blue'], range(1, TemplateContent::MAX_LABELS + 1)));

        $this->adopt($idea, ['template' => $template->id, 'dry' => true])->assertJsonPath('data.adoptIdea.ok', false);
        $this->adopt($idea, ['template' => $template->id])->assertJsonPath('data.adoptIdea.ok', false)->assertJsonPath('data.adoptIdea.projectId', null);

        $this->assertSame($projects, Project::query()->count());
        $this->assertSame(IdeaState::OPEN, $idea->fresh()->status);
    }
}
