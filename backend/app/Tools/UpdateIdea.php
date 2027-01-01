<?php

namespace App\Tools;

use App\Models\Idea;
use App\Models\User;
use App\Planer\RichText\MarkdownToTiptap;
use App\Planer\RichText\Mode;
use App\Planer\RichText\TiptapToMarkdown;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * update_idea (Auftrag 90): change title and description of an idea you may change. append adds to the description
 * instead of replacing it; if_updated_at (from get_idea) keeps an unseen change of somebody else from being overwritten.
 * implemented_by or implemented_at mark the idea as implemented (adopted, archived), archived moves it to the archive or
 * back (Auftrag 110); both also work on an adopted idea. All of one call or nothing.
 */
class UpdateIdea extends Tool
{
    private const READ = <<<'GRAPHQL'
        query ($id: ID!) { idea(id: $id) { id description } }
        GRAPHQL;

    private const MUTATION = <<<'GRAPHQL'
        mutation ($id: ID!, $input: UpdateIdeaInput!) {
          updateIdea(id: $id, input: $input) { id }
        }
        GRAPHQL;

    private const IMPLEMENTED = <<<'GRAPHQL'
        mutation ($id: ID!, $ref: String, $at: Date) {
          markIdeaImplemented(id: $id, implementedRef: $ref, implementedAt: $at) { id }
        }
        GRAPHQL;

    private const RESULT = <<<'GRAPHQL'
        query ($id: ID!) { idea(id: $id) { id title status updatedAt archivedAt implementedRef implementedAt project { id name } } }
        GRAPHQL;

    public function name(): string
    {
        return 'update_idea';
    }

    public function description(): string
    {
        return 'Changes an idea (an adopted one: only the last three fields).';
    }

    public function schema(): array
    {
        return Schema::input([
            'id' => Schema::string('Idea ID.'),
            'title' => Schema::string('2-200 characters.'),
            'description' => Schema::string('Markdown.'),
            'mode' => Schema::string('Default replace.', ['replace', 'append']),
            'if_updated_at' => Schema::string('updated_at from get_idea.'),
            'implemented_by' => Schema::string('Order or PR; adopts and archives.'),
            'implemented_at' => Schema::string('YYYY-MM-DD.'),
            'archived' => Schema::boolean('Archive or bring back.'),
        ], ['id']);
    }

    public function handle(User $actor, array $arguments): ToolResult
    {
        $validated = $this->validate($arguments, [
            'id' => ['required'],
            'title' => ['sometimes', 'string', 'min:2', 'max:200'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'mode' => ['sometimes', 'in:replace,append'],
            'if_updated_at' => ['sometimes', 'nullable', 'date'],
            'implemented_by' => ['sometimes', 'nullable', 'string', 'max:255'],
            'implemented_at' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'archived' => ['sometimes', 'boolean'],
        ], ['id.required' => 'Give the idea id (see list_ideas).', 'mode.in' => 'mode must be replace (default) or append.', 'implemented_at.date_format' => 'implemented_at must be YYYY-MM-DD.']);

        $edits = array_key_exists('title', $validated) || array_key_exists('description', $validated);
        $implemented = isset($validated['implemented_by']) || isset($validated['implemented_at']);

        if (! $edits && ! $implemented && ! isset($validated['archived'])) {
            return ToolResult::error('Give a title, a description, implemented_by, implemented_at or archived.');
        }

        $id = (string) $validated['id'];
        $input = [];
        $warnings = [];

        if (array_key_exists('title', $validated)) {
            $input['title'] = $validated['title'];
        }

        if (array_key_exists('description', $validated)) {
            $markdown = (string) ($validated['description'] ?? '');

            if (($validated['mode'] ?? 'replace') === 'append' && trim($markdown) !== '') {
                $present = $this->graphql($actor, self::READ, ['id' => $id])['idea'];

                if ($present === null) {
                    return ToolResult::error('Idea not found or not accessible.');
                }

                $before = $present['description'] === null ? '' : TiptapToMarkdown::convert($present['description']);
                $markdown = $before === '' ? $markdown : $before."\n\n".$markdown;
            }

            $result = MarkdownToTiptap::convert($markdown, Mode::Lenient);
            $input['description'] = $result->doc['content'] === [] ? null : $result->doc;
            $warnings = array_map(fn ($warning): array => $warning->toArray(), $result->warnings);
        }

        if (isset($validated['if_updated_at'])) {
            $input['ifUpdatedAt'] = $validated['if_updated_at'];
        }

        $idea = DB::transaction(function () use ($actor, $id, $input, $edits, $implemented, $validated): array {
            // Without a title or a description the mutation does not check it. Only an idea the person sees: the message
            // names its time. For any other the mutation below refuses.
            if (! $edits && isset($input['ifUpdatedAt'])) {
                $at = Idea::query()->visibleTo($actor)->whereKey($id)->lockForUpdate()->first()?->updated_at;

                if ($at !== null && ! $at->equalTo(Carbon::parse($input['ifUpdatedAt']))) {
                    throw ValidationException::withMessages(['if_updated_at' => __('ideas.conflict', ['at' => $at->toIso8601String()])]);
                }
            }

            if ($edits) {
                $this->graphql($actor, self::MUTATION, ['id' => $id, 'input' => $input]);
            }

            if ($implemented) {
                $this->graphql($actor, self::IMPLEMENTED, ['id' => $id]
                    + (isset($validated['implemented_by']) ? ['ref' => $validated['implemented_by']] : [])
                    + (isset($validated['implemented_at']) ? ['at' => $validated['implemented_at']] : []));
            }

            if (isset($validated['archived'])) {
                $mutation = $validated['archived'] ? 'archiveIdea' : 'unarchiveIdea';
                $this->graphql($actor, 'mutation ($id: ID!) { '.$mutation.'(id: $id) { id } }', ['id' => $id]);
            }

            return $this->graphql($actor, self::RESULT, ['id' => $id])['idea'];
        });
        $idea['status'] = strtolower($idea['status']);

        foreach (['updatedAt' => 'updated_at', 'archivedAt' => 'archived_at', 'implementedRef' => 'implemented_ref', 'implementedAt' => 'implemented_at'] as $field => $name) {
            if ($idea[$field] !== null) {
                $idea[$name] = $idea[$field];
            }

            unset($idea[$field]);
        }

        return ToolResult::json(array_filter(['idea' => $idea, 'warnings' => $warnings], fn ($value): bool => $value !== []));
    }
}
