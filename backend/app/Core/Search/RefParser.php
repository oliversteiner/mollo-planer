<?php

namespace App\Core\Search;

/**
 * Finds references like "k-1460" in a text (global search by reference, Auftrag 127).
 *
 * - Prefixes k, t, m, p, i, d; three spellings each (t-123, t123, t 123), capitals do not matter. A bare number is
 *   no reference.
 * - A capital M directly followed by digits ("M13") is the number of a milestone in the current project, but only
 *   when the caller has a project (milestoneNumbers). Without a project, or in lower case, it is the milestone id.
 * - A range "k-2966..k-2970" gives the single references.
 * - At most 10 references, each once, in the order of the text. "k-new-1" (a dry run id) is no reference.
 *
 * The same cases run against the parser of the frontend (tests/Fixtures/refs.json): keep both in step.
 */
final class RefParser
{
    public const int MAX = 10;

    private const string PREFIXES = 'ktmpid';

    /**
     * @return list<Ref>
     */
    public static function parse(string $input, bool $milestoneNumbers = false): array
    {
        $pattern = '/(?<![A-Za-z0-9_])(['.self::PREFIXES.'])(?:-|\s)?(\d{1,9})(?:\.\.(?:\1-?)?(\d{1,9}))?(?![A-Za-z0-9_])/i';

        if (preg_match_all($pattern, $input, $matches, PREG_SET_ORDER) === false) {
            return [];
        }

        $refs = [];

        foreach ($matches as $match) {
            $prefix = strtolower($match[1]);
            $first = (int) $match[2];
            $last = isset($match[3]) ? (int) $match[3] : $first;

            // "M13": the capital letter glued to the digits, no hyphen and no space.
            $isNumber = $milestoneNumbers && $match[1] === 'M' && preg_match('/^M\d/', $match[0]) === 1 && $last === $first;
            $letter = $isNumber ? Ref::NUMBER : $prefix;

            for ($n = $first; $n <= $last && count($refs) < self::MAX * 4; $n++) {
                $refs[$letter.':'.$n] ??= new Ref($letter, $n);
            }
        }

        return array_slice(array_values($refs), 0, self::MAX);
    }
}
