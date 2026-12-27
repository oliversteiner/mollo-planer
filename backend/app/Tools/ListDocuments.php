<?php

namespace App\Tools;

use App\Enums\DocumentKind;
use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use App\Services\DocumentAccessService;
use App\Tools\Support\LikeSearch;
use App\Tools\Support\McpCursor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/**
 * list_documents (Auftrag 124 A): the documents of a project the person may read, without those in the trash and without
 * their content, last changed first.
 */
class ListDocuments extends Tool
{
    public function __construct(private readonly DocumentAccessService $access) {}

    public function name(): string
    {
        return 'list_documents';
    }

    public function description(): string
    {
        return 'Documents of a project you may read, without content, last changed first.';
    }

    public function readOnly(): bool
    {
        return true;
    }

    public function schema(): array
    {
        return Schema::input([
            'project_id' => Schema::string(),
            'kind' => Schema::string('As in create_document.'),
            'query' => Schema::string('Part of the title.'),
            'limit' => Schema::integer('1-100, default 15.'),
            'cursor' => Schema::string('next_cursor.'),
        ], ['project_id']);
    }

    public function handle(User $actor, array $arguments): ToolResult
    {
        $validated = $this->validate($arguments, [
            'project_id' => ['required', 'integer'],
            'kind' => ['sometimes', 'nullable', Rule::enum(DocumentKind::class)],
            'query' => ['sometimes', 'nullable', 'string', 'max:160'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'cursor' => ['sometimes', 'nullable', 'string', 'max:256'],
        ], [
            'project_id.required' => 'Give the project_id (see list_projects).',
            'kind.enum' => 'kind is one of '.implode(', ', array_column(DocumentKind::cases(), 'value')).'.',
        ]);

        $limit = (int) ($validated['limit'] ?? 15);
        $cursor = McpCursor::decode($validated['cursor'] ?? null, ['at', 'id']);
        $project = Project::query()->visibleTo($actor)->with('members')->find((int) $validated['project_id']);

        if ($project === null) {
            return ToolResult::error('Project not found or not accessible.');
        }

        $documents = Document::query()
            ->select(['id', 'project_id', 'owner_id', 'title', 'kind', 'project_access', 'revision', 'updated_at', 'deleted_at'])
            ->visibleTo($actor)
            ->where('documents.project_id', $project->getKey())
            ->with('owner:id,name,is_agent')
            ->when(isset($validated['kind']), fn (Builder $query) => $query->where('documents.kind', $validated['kind']))
            ->when(isset($validated['query']) && trim($validated['query']) !== '', fn (Builder $query) => LikeSearch::where($query, 'documents.title', trim($validated['query'])))
            ->when($cursor !== null, fn (Builder $query) => $query->where(fn (Builder $after) => $after
                ->where('documents.updated_at', '<', $cursor['at'])
                ->orWhere(fn (Builder $same) => $same->where('documents.updated_at', $cursor['at'])->where('documents.id', '<', (int) $cursor['id']))))
            ->orderByDesc('documents.updated_at')
            ->orderByDesc('documents.id')
            ->limit($limit + 1)
            ->get();

        $hasMore = $documents->count() > $limit;
        $documents = $documents->take($limit)->values()->each(fn (Document $document) => $document->setRelation('project', $project));
        $this->access->preload($actor, $documents);
        $last = $documents->last();

        return ToolResult::json([
            'documents' => $documents->map(fn (Document $document): array => [
                'id' => 'd-'.$document->getKey(),
                'title' => $document->title,
                'kind' => $document->kind->value,
                'access' => $this->access->levelOf($actor, $document)->value,
                'owner' => $document->owner === null ? null : ['name' => $document->owner->name, 'is_agent' => $document->owner->is_agent],
                'revision' => $document->revision,
                'updated_at' => $document->updated_at?->toISOString(),
            ])->all(),
            'next_cursor' => $hasMore && $last instanceof Document ? McpCursor::encode(['at' => (string) $last->getRawOriginal('updated_at'), 'id' => (int) $last->getKey()]) : null,
            'has_more' => $hasMore,
        ]);
    }
}
