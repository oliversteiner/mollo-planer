<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Notifications\Events\NotificationSending;

/**
 * No mail to a deactivated person (Auftrag 111), whatever the notification. Asked when the mail is sent, so a mail that
 * waited in the queue while the person was deactivated stays back too.
 */
class SkipDeactivatedRecipients
{
    /** False stops the notification; null leaves the decision to the others. */
    public function handle(NotificationSending $event): ?bool
    {
        return $event->notifiable instanceof User && $event->notifiable->isDeactivated() ? false : null;
    }
}
