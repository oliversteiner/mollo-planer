<?php

namespace App\Support;

/**
 * The commit of a task (Auftrag 87). People type «None» (the iPad capitalises the start of a sentence), « none » or a
 * hash in capitals, and mean the same as the stored forms: `none` and a lower-case hash. This is the one place that
 * says so; the model, the import of a plan (also update_tasks) and with them the GraphQL mutations use it before
 * anything is checked. A value that is neither stays as typed (trimmed), so that the rules can refuse it.
 */
final class CommitValue
{
    public static function normalize(?string $commit): ?string
    {
        if ($commit === null) {
            return null;
        }

        $trimmed = trim($commit);

        if (strcasecmp($trimmed, 'none') === 0) {
            return 'none';
        }

        return preg_match('/^[0-9a-f]{7,40}$/i', $trimmed) === 1 ? strtolower($trimmed) : $trimmed;
    }

    /**
     * The commits of a task as a list (Auftrag 48): the old text «a, b» or «a,b», or a list; every entry normalised,
     * the same hash only once, empty entries left out. `none` stays an entry, the rules decide whether it may stand.
     *
     * @param  string|list<mixed>|null  $value
     * @return list<string>
     */
    public static function list(string|array|null $value): array
    {
        $parts = is_array($value)
            ? array_map(fn (mixed $part): string => is_string($part) ? $part : (string) json_encode($part), $value)
            : preg_split('/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY);

        $list = [];

        foreach ($parts ?: [] as $part) {
            $normalized = self::normalize($part);

            if ($normalized !== null && $normalized !== '' && array_filter($list, fn (string $entry): bool => self::sameCommit($entry, $normalized)) === []) {
                $list[] = $normalized;
            }
        }

        return $list;
    }

    /** The same commit: equal, or one is the abbreviation (the start) of the other, as git shortens hashes. */
    public static function sameCommit(string $a, string $b): bool
    {
        return $a === $b || (self::isHash($a) && self::isHash($b) && (str_starts_with($a, $b) || str_starts_with($b, $a)));
    }

    /** A hash as stored: 7 to 40 lower-case hex characters. */
    public static function isHash(string $value): bool
    {
        return preg_match('/^[0-9a-f]{7,40}$/', $value) === 1;
    }

    /**
     * Normalises the commit of every task of a plan document (the import reads it before it validates).
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    public static function inDocument(array $document): array
    {
        foreach ($document['milestones'] ?? [] as $mi => $milestone) {
            foreach (is_array($milestone) ? ($milestone['todos'] ?? []) : [] as $ti => $todo) {
                foreach (is_array($todo) ? ($todo['tasks'] ?? []) : [] as $ki => $task) {
                    if (is_array($task) && isset($task['commit']) && is_string($task['commit'])) {
                        $document['milestones'][$mi]['todos'][$ti]['tasks'][$ki]['commit'] = self::normalize($task['commit']);
                    }

                    if (is_array($task) && isset($task['commits']) && is_array($task['commits'])) {
                        $document['milestones'][$mi]['todos'][$ti]['tasks'][$ki]['commits'] = array_map(
                            fn (mixed $entry): mixed => is_string($entry) ? self::normalize($entry) : $entry,
                            $task['commits'],
                        );
                    }
                }
            }
        }

        return $document;
    }
}
