<?php

namespace App\Tools;

use App\Models\User;
use App\Planer\RichText\MarkdownToTiptap;
use App\Planer\RichText\Mode;
use Illuminate\Validation\ValidationException;

class CreateIdea extends Tool
{
    public function name(): string
    {
        return 'create_idea';
    }

    public function description(): string
    {
        return 'Saves a private idea, or proposes a project or an addition to a person: for (email) and kind; they adopt or discard it. With for, draft is required.';
    }

    private const MUTATION = <<<'GRAPHQL'
        mutation ($input: CreateIdeaInput!) {
          createIdea(input: $input) { id title status kind addressedTo { email } project { id name } }
        }
        GRAPHQL;

    private const MISSING_DRAFT = 'A proposal (for) needs a draft, else the person cannot adopt it. Smallest valid draft for kind "project": {"format":"planer-v2","revision":0,"project":{"name":"Name","locale":"de","members":[]},"milestones":[{"id":"m-new-1","title":"Start","todos":[{"id":"t-new-1","title":"First","tasks":[{"id":"k-new-1","title":"Task","status":"planned"}]}]}]}. The same shape works for kind "plan" (with project_id); its project part is ignored. The draft brings the labels of the project: "labels":[{"key":"feature","color":"blue"}] in "project" (key lowercase, color one of gray, red, orange, yellow, green, cyan, blue, indigo, purple, pink); tasks refer to the keys. Without labels the project starts with none.';

    public function schema(): array
    {
        return Schema::input([
            'title' => Schema::string('Title, 2-200 characters.'),
            'description' => Schema::string('Markdown.'),
            'project_id' => Schema::string('Project ID, or leave out.'),
            'draft' => Schema::object(null, 'planer-v2 plan; required with for.'),
            'for' => Schema::string('Email of the person to propose it to.'),
            'kind' => Schema::string('With for: project (new) or plan (into project_id).', ['project', 'plan']),
        ], ['title']);
    }

    public function handle(User $actor, array $arguments): ToolResult
    {
        $validated = $this->validate(
            $arguments,
            [
                'title' => ['required', 'string', 'min:2', 'max:200'],
                'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
                'project_id' => ['sometimes', 'nullable'],
                'draft' => ['sometimes', 'nullable'],
                'for' => ['sometimes', 'nullable', 'string', 'max:255'],
                'kind' => ['sometimes', 'nullable', 'in:project,plan'],
            ],
            ['title.required' => 'Give the title of the idea (2 to 200 characters).', 'kind.in' => 'kind must be project or plan.'],
        );

        $warnings = [];
        $description = null;

        if (! empty($validated['description'])) {
            $result = MarkdownToTiptap::convert($validated['description'], Mode::Lenient);
            $description = $result->doc['content'] === [] ? null : $result->doc;
            $warnings = array_map(fn ($warning): array => $warning->toArray(), $result->warnings);
        }

        $draft = $validated['draft'] ?? null;

        if (! empty($validated['for']) && ($draft === null || $draft === '' || $draft === [])) {
            throw ValidationException::withMessages(['draft' => self::MISSING_DRAFT]);
        }

        $idea = $this->graphql($actor, self::MUTATION, ['input' => array_filter([
            'title' => $validated['title'],
            'description' => $description,
            'projectId' => isset($validated['project_id']) ? (string) $validated['project_id'] : null,
            'draft' => is_array($draft) ? json_encode($draft, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $draft,
            'addressedToEmail' => $validated['for'] ?? null,
            'kind' => isset($validated['kind']) ? strtoupper($validated['kind']) : null,
        ], fn ($value): bool => $value !== null)])['createIdea'];

        $idea['kind'] = $idea['kind'] === null ? null : strtolower($idea['kind']);
        $idea['for'] = $idea['addressedTo']['email'] ?? null;
        unset($idea['addressedTo']);

        $payload = ['idea' => $idea];

        if ($warnings !== []) {
            $payload['warnings'] = $warnings;
        }

        return ToolResult::json($payload);
    }
}
