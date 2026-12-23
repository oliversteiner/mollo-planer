<?php

namespace App\GraphQL\Queries;

use App\Core\Search\GlobalSearch as Search;
use App\Core\Search\SearchHit;
use App\GraphQL\Concerns\ResolvesViewer;
use Nuwave\Lighthouse\Support\Contracts\GraphQLContext;

/**
 * Query.globalSearch: the search by reference (Auftrag 127). The work is in App\Core\Search\GlobalSearch, so the MCP
 * tool can use it too.
 */
class GlobalSearch
{
    use ResolvesViewer;

    public function __construct(private readonly Search $search) {}

    /**
     * @param  array{query: string, projectId?: int|string|null}  $args
     * @return array{refs: list<array<string, mixed>>, missing: list<string>}
     */
    public function __invoke(mixed $root, array $args, GraphQLContext $context): array
    {
        $projectId = $args['projectId'] ?? null;
        $result = $this->search->search($this->viewer($context), trim($args['query']), $projectId !== null ? (int) $projectId : null);

        return [
            'refs' => array_map(fn (SearchHit $hit): array => get_object_vars($hit), $result['refs']),
            'missing' => $result['missing'],
        ];
    }
}
