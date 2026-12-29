<?php

namespace App\Core\Activity;

use Illuminate\Console\Events\CommandStarting;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** The activity log of the base (Auftrag 53, docs/protokoll.md). The app registers what it records in ActivityTypes. */
class ActivityServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singletonIf(ActivityTypes::class);
        $this->app->scoped(ActivityContext::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            Event::listen(CommandStarting::class, $this->markScheduler(...));
        }
    }

    /**
     * The scheduler starts its commands as processes of their own. They inherit the environment, and so know that no
     * person typed them.
     */
    private function markScheduler(CommandStarting $event): void
    {
        if (in_array($event->command, ['schedule:run', 'schedule:work'], true)) {
            $_ENV[ActivityContext::CHANNEL_VARIABLE] = ActivityChannel::SYSTEM->value;
            $this->app->forgetInstance(ActivityContext::class);
        }
    }
}
