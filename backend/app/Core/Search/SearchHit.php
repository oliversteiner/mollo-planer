<?php

namespace App\Core\Search;

/** One thing the search found, ready for GraphQL (type SearchHit). */
final readonly class SearchHit
{
    public function __construct(
        public string $kind,
        public int $id,
        public string $ref,
        public string $title,
        public string $context,
        public ?int $projectId,
        public ?string $status,
        public bool $trashed,
        public bool $archived,
    ) {}
}
