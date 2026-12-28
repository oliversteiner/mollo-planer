<?php

namespace App\Core\Translation;

/** An error makes the check of a stable language fail, a warning does not, a note is only told (drafts). */
enum Severity: string
{
    case NOTE = 'note';
    case WARNING = 'warning';
    case ERROR = 'error';

    public function rank(): int
    {
        return match ($this) {
            self::NOTE => 0,
            self::WARNING => 1,
            self::ERROR => 2,
        };
    }
}
