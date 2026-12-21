<?php

namespace App\Core\Search;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * The search by reference (Auftrag 127): reads the references of a text, asks each registered kind once and
 * returns the hits in the order of the text. Title and full text search come later and use the same registration.
 */
final class GlobalSearch
{
    /** @var array<string, SearchKind> */
    private array $kinds = [];

    /**
     * @param  iterable<SearchKind>  $kinds
     */
    public function __construct(iterable $kinds)
    {
        foreach ($kinds as $kind) {
            $this->kinds[$kind->prefix()] = $kind;
        }
    }

    /**
     * @return array{refs: list<SearchHit>, missing: list<string>}
     */
    public function search(Authenticatable $viewer, string $query, ?int $projectId = null): array
    {
        $refs = RefParser::parse($query, $projectId !== null);

        if ($refs === []) {
            return ['refs' => [], 'missing' => []];
        }

        $found = [];

        foreach ($this->group($refs) as $prefix => $numbers) {
            if ($prefix === Ref::NUMBER) {
                $kind = $this->kinds['m'] ?? null;
                $found[$prefix] = $kind instanceof SearchesByNumber && $projectId !== null ? $kind->hitsByNumber($viewer, $projectId, $numbers) : [];
            } else {
                $found[$prefix] = isset($this->kinds[$prefix]) ? $this->kinds[$prefix]->hits($viewer, $numbers) : [];
            }
        }

        $hits = [];
        $missing = [];

        foreach ($refs as $ref) {
            $hit = $found[$ref->prefix][$ref->number] ?? null;

            if ($hit === null) {
                $missing[] = $ref->text();
            } else {
                // "M2" and "m-5" can name the same milestone: it shows once.
                $hits[$hit->kind.':'.$hit->id] ??= $hit;
            }
        }

        return ['refs' => array_values($hits), 'missing' => $missing];
    }

    /**
     * @param  list<Ref>  $refs
     * @return array<string, list<int>>
     */
    private function group(array $refs): array
    {
        $groups = [];

        foreach ($refs as $ref) {
            $groups[$ref->prefix][] = $ref->number;
        }

        return $groups;
    }
}
