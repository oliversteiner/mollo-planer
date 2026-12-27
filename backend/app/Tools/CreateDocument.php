<?php

namespace App\Tools;

use App\Enums\DocumentAccess;
use App\Enums\DocumentKind;
use App\Models\Project;
use App\Models\User;
use App\Tools\Support\DocumentMarkdown;
use Illuminate\Validation\Rule;

/**
 * create_document (Auftrag 124 A): a new document of the project; its owner is the person of the token. The rights and
 * the rules of the editor apply through createDocument.
 */
class CreateDocument extends Tool
{
    private const MUTATION = <<<'GRAPHQL'
        mutation ($input: CreateDocumentInput!) {
          createDocument(input: $input) { id title revision }
        }
        GRAPHQL;

    public function name(): string
    {
        return 'create_document';
    }

    public function description(): string
    {
        return 'Creates a document in a project; you own it.';
    }

    public function schema(): array
    {
        return Schema::input([
            'project_id' => Schema::string(),
            'title' => Schema::string(),
            'content' => Schema::string('Markdown, no HTML or images, max 200000 characters.'),
            'kind' => Schema::string('Default other.', array_column(DocumentKind::cases(), 'value')),
            'project_access' => Schema::string('For all members, default read.', self::accessLevels()),
        ], ['project_id', 'title', 'content']);
    }

    public function handle(User $actor, array $arguments): ToolResult
    {
        $validated = $this->validate($arguments, [
            'project_id' => ['required', 'integer'],
            'title' => ['required', 'string'],
            'content' => ['required', 'string'],
            'kind' => ['sometimes', 'nullable', Rule::enum(DocumentKind::class)],
            'project_access' => ['sometimes', 'nullable', Rule::in(self::accessLevels())],
        ], ['project_id.required' => 'Give the project_id (see list_projects).']);

        if (Project::query()->visibleTo($actor)->whereKey((int) $validated['project_id'])->doesntExist()) {
            return ToolResult::error('Project not found or not accessible.');
        }

        $document = $this->graphql($actor, self::MUTATION, ['input' => [
            'projectId' => (string) $validated['project_id'],
            'title' => $validated['title'],
            'contentJson' => DocumentMarkdown::toJson($validated['content'], 'content'),
            'kind' => strtoupper($validated['kind'] ?? DocumentKind::OTHER->value),
            'projectAccess' => strtoupper($validated['project_access'] ?? DocumentAccess::READ->value),
        ]])['createDocument'];

        return ToolResult::json(['document' => ['id' => 'd-'.$document['id'], 'title' => $document['title'], 'revision' => $document['revision']]]);
    }

    /**
     * What all members of the project may get; "manage" is only ever the access of a person.
     *
     * @return list<string>
     */
    private static function accessLevels(): array
    {
        return [DocumentAccess::NONE->value, DocumentAccess::READ->value, DocumentAccess::EDIT->value];
    }
}
