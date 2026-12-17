<?php

namespace App\Assistant;

/**
 * The words of the app in what Claude writes (Auftrag 121 C1, glossar-apps.md): in German "Milestone", "ToDo", "Task",
 * "Zeitachse", and a device-neutral "wähle" instead of "klicke". The prompt asks for them; this is the net under it
 * for the slips that remain. English text is left as it is.
 */
final class Glossary
{
    public static function apply(string $text, ?string $locale = null): string
    {
        if (($locale ?? app()->getLocale()) !== 'de') {
            return $text;
        }

        $text = (string) preg_replace_callback('/\bMeilenstein(e|en|s)?\b/u', fn (array $match): string => ($match[1] ?? '') === '' ? 'Milestone' : 'Milestones', $text);
        $text = (string) preg_replace('/\bTime-?line\b/iu', 'Zeitachse', $text);
        $text = (string) preg_replace_callback('/\bTo-?do(s)?\b/iu', fn (array $match): string => 'ToDo'.($match[1] ?? ''), $text);

        return (string) preg_replace_callback('/\b([Kk])lick(?:e|en) (?:mit der Maus )?(?:auf )?/u', fn (array $match): string => $match[1] === 'K' ? 'Wähle ' : 'wähle ', $text);
    }
}
