<?php

namespace App\Tools;

use App\Models\User;
use App\Planer\RichText\MarkdownToTiptap;
use App\Planer\RichText\Mode;
use App\Planer\RichText\TiptapToMarkdown;

/**
 * update_idea (Auftrag 90): change title and description of an idea you may change. append adds to the description
 * instead of replacing it; if_updated_at (from get_idea) keeps an unseen change of somebody else from being overwritten.
 */
class UpdateIdea extends Tool
{
    private const READ = <<<'GRAPHQL'
        query ($id: ID!) { idea(id: $id) { id description } }
        GRAPHQL;

    private const MUTATION = <<<'GRAPHQL'
        mutation ($id: ID!, $input: UpdateIdeaInput!) {
          updateIdea(id: $id, input: $input) { id title status updatedAt project { id name } }
        }
        GRAPHQL;

    public function name(): string
    {
        return 'update_idea';
    }

    public function description(): string
    {
        return 'Changes title and/or description of an idea; append adds to the description. Not an adopted idea.';
    }

    public function schema(): array
    {
        return Schema::input([
            'id' => Schema::string('Idea ID.'),
            'title' => Schema::string('New title, 2-200 characters.'),
            'description' => Schema::string('Markdown.'),
            'mode' => Schema::string('replace (default) or append.', ['replace', 'append']),
            'if_updated_at' => Schema::string('updated_at from get_idea; saves nothing if changed since.'),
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
        ], ['id.required' => 'Give the idea id (see list_ideas).', 'mode.in' => 'mode must be replace (default) or append.']);

        if (! array_key_exists('title', $validated) && ! array_key_exists('description', $validated)) {
            return ToolResult::error('Give a title, a description, or both.');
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

        $idea = $this->graphql($actor, self::MUTATION, ['id' => $id, 'input' => $input])['updateIdea'];
        $idea['status'] = strtolower($idea['status']);
        $idea['updated_at'] = $idea['updatedAt'];
        unset($idea['updatedAt']);

        return ToolResult::json(array_filter(['idea' => $idea, 'warnings' => $warnings], fn ($value): bool => $value !== []));
    }
}
