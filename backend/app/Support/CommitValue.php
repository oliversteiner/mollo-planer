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
                }
            }
        }

        return $document;
    }
}
