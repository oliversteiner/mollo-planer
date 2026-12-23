<?php

namespace App\Assistant;

use App\Enums\Right;
use App\Models\Project;
use App\Models\User;
use App\Support\Rights;
use App\Support\TextSearch;

/**
 * The project the person named in the first message of a chat (Auftrag 121 B1, A-17): when the assistant starts on
 * "Automatisch" and exactly one project the person may plan in is named by its whole name (without case and accents),
 * the chat goes on in it. Only the first message counts, so a later button such as "Neues Projekt" is not overridden
 * by a name said before. The project must be one the person may import into (planer.import), the same as the field
 * "Projekt" lists (Auftrag 121 C9).
 */
final class NamedProject
{
    /**
     * @param  list<array{role: string, content: string}>  $messages
     */
    public static function find(User $viewer, array $messages, ?PlanTargetKind $targetKind): ?Project
    {
        if ($targetKind === PlanTargetKind::IDEA) {
            return null;
        }

        $said = array_values(array_filter($messages, fn (array $message): bool => $message['role'] === 'user'));

        if (count($said) !== 1) {
            return null;
        }

        $text = TextSearch::normalize($said[0]['content']);
        $named = Project::query()->visibleTo($viewer)->whereNull('archived_at')->get()->filter(function (Project $project) use ($text): bool {
            $name = TextSearch::normalize((string) $project->name);

            return $name !== '' && preg_match('/(?<![\\p{L}\\p{N}])'.preg_quote($name, '/').'(?![\\p{L}\\p{N}])/u', $text) === 1;
        });

        if ($named->count() !== 1) {
            return null;
        }

        $project = $named->first();

        // The field "Projekt" lists the projects with planer.import: the server takes a named project only under the same right.
        return Rights::allows($viewer, Right::PLANER_IMPORT, $project) && PlanChoices::mayPlanIn($viewer, $project, $targetKind) ? $project : null;
    }
}
