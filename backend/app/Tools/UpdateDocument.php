<?php

namespace App\Tools;

use App\Enums\DocumentKind;
use App\Models\Document;
use App\Models\User;
use App\Tools\Support\DocumentMarkdown;
use App\Tools\Support\ToolArguments;
use Illuminate\Validation\Rule;

/**
 * update_document (Auftrag 124 A): title, kind and content of a document the person may edit. base_revision is required,
 * so nobody's unseen change is overwritten; every save writes a version, as in the app.
 */
class UpdateDocument extends Tool
{
    private const MUTATION = <<<'GRAPHQL'
        mutation ($id: ID!, $revision: Int!, $input: UpdateDocumentInput!) {
          updateDocument(id: $id, revision: $revision, input: $input) { id title revision }
        }
        GRAPHQL;

    public function name(): string
    {
        return 'update_document';
    }

    public function description(): string
    {
        return 'Changes title, kind or content of a document as a new version. Replace content only when asked to.';
    }

    public function schema(): array
    {
        return Schema::input([
            'document_id' => Schema::string('d-<id> or number.'),
            'base_revision' => Schema::integer('revision from get_document.'),
            'title' => Schema::string(),
            'content' => Schema::string('Markdown, replaces everything.'),
            'append' => Schema::string('Markdown added at the end.'),
            'kind' => Schema::string('As in create_document.'),
        ], ['document_id', 'base_revision']);
    }

    public function handle(User $actor, array $arguments): ToolResult
    {
        $validated = $this->validate($arguments, [
            'document_id' => ['required'],
            'base_revision' => ['required', 'integer', 'min:1'],
            'title' => ['sometimes', 'string', 'filled'],
            'content' => ['sometimes', 'string', 'prohibits:append'],
            'append' => ['sometimes', 'string', 'filled'],
            'kind' => ['sometimes', Rule::enum(DocumentKind::class)],
        ], [
            'document_id.required' => 'Give the document_id (see list_documents).',
            'base_revision.required' => 'Give base_revision: the revision from get_document.',
            'kind.enum' => 'kind is one of '.implode(', ', array_column(DocumentKind::cases(), 'value')).'.',
            'content.prohibits' => 'Give content (replaces everything) or append (adds at the end), not both.',
        ]);

        if (array_intersect(['title', 'content', 'append', 'kind'], array_keys($validated)) === []) {
            return ToolResult::error('Give a title, a kind, content or append.');
        }

        $document = Document::query()->visibleTo($actor)->find(ToolArguments::id($validated['document_id'], 'd', 'document_id'));

        if ($document === null) {
            return ToolResult::error('Document not found or not accessible.');
        }

        $input = array_intersect_key($validated, ['title' => true]);

        if (isset($validated['kind'])) {
            $input['kind'] = strtoupper($validated['kind']);
        }

        if (isset($validated['content'])) {
            $input['contentJson'] = DocumentMarkdown::toJson($validated['content'], 'content');
        }

        if (isset($validated['append'])) {
            // Read on its own first: the lines of an error are those of the text that was sent.
            DocumentMarkdown::toJson($validated['append'], 'append');
            $before = rtrim($document->content);
            $input['contentJson'] = DocumentMarkdown::toJson($before === '' ? $validated['append'] : $before."\n\n".$validated['append'], 'append');
        }

        // The revision the content was read at is the one the mutation compares: a save in between is a conflict.
        $saved = $this->graphql($actor, self::MUTATION, [
            'id' => (string) $document->getKey(),
            'revision' => (int) $validated['base_revision'],
            'input' => $input,
        ])['updateDocument'];

        return ToolResult::json(['document' => [
            'id' => 'd-'.$saved['id'],
            'title' => $saved['title'],
            'revision' => $saved['revision'],
            'changed' => $saved['revision'] !== (int) $validated['base_revision'],
        ]]);
    }
}
