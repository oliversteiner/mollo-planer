<?php

namespace App\Console;

use Illuminate\Console\Events\CommandStarting;

/**
 * The language of the output of every artisan command (CONSOLE_LOCALE, default en), set in one place when a command
 * starts, independent of APP_LOCALE: this is an open-source app, the console speaks English unless told otherwise.
 * The queue worker and the scheduler keep the application language, because they write mails; mails to a person use
 * their own language or app.default_locale (User::accountLocale), never this one.
 */
class ConsoleLocale
{
    /** Commands that run jobs and scheduled work: they stay in the application language. */
    private const KEEP_APP_LOCALE = ['queue:work', 'queue:listen', 'schedule:run', 'schedule:work'];

    public function starting(CommandStarting $event): void
    {
        if (in_array($event->command, self::KEEP_APP_LOCALE, true)) {
            return;
        }

        app()->setLocale((string) config('app.console_locale'));
    }
}
