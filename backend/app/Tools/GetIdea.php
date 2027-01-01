<?php

namespace App\Tools;

use App\Models\User;
use App\Planer\RichText\TiptapToMarkdown;

/**
 * get_idea (Auftrag 90): one idea in full, with the state (updated_at) that update_idea can check.
 */
class GetIdea extends Tool
{
    private const QUERY = <<<'GRAPHQL'
        query ($id: ID!) {
          idea(id: $id) {
            id title description status updatedAt visibleToProject viewerCanUpdate
            archivedAt implementedRef implementedAt todos { id }
            project { id name }
            author { email }
          }
        }
        GRAPHQL;

    public function name(): string
    {
        return 'get_idea';
    }

    public function description(): string
    {
        return 'One idea in full (Markdown).';
    }

    public function readOnly(): bool
    {
        return true;
    }

    public function schema(): array
    {
        return Schema::input([
            'id' => Schema::string('Idea ID.'),
        ], ['id']);
    }

    public function handle(User $actor, array $arguments): ToolResult
    {
        $validated = $this->validate($arguments, [
            'id' => ['required'],
        ], ['id.required' => 'Give the idea id (see list_ideas).']);

        $idea = $this->graphql($actor, self::QUERY, ['id' => (string) $validated['id']])['idea'];

        if ($idea === null) {
            return ToolResult::error('Idea not found or not accessible.');
        }

        $markdown = $idea['description'] === null ? '' : TiptapToMarkdown::convert($idea['description']);

        return ToolResult::json(['idea' => [
            'id' => $idea['id'],
            'title' => $idea['title'],
            'description' => $markdown,
            'status' => strtolower($idea['status']),
            'project' => $idea['project'],
            'visible_to_project' => $idea['visibleToProject'],
            'author' => $idea['author']['email'] ?? null,
            'can_update' => $idea['viewerCanUpdate'],
            'updated_at' => $idea['updatedAt'],
            'archived_at' => $idea['archivedAt'],
            'implemented_ref' => $idea['implementedRef'],
            'implemented_at' => $idea['implementedAt'],
            'todos' => array_map(fn (array $todo): string => 't-'.$todo['id'], $idea['todos']),
        ]]);
    }
}
