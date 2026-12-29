<?php

namespace App\Core\Activity;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Who acts and through which entrance, for every entry of the activity log (docs/protokoll.md §5). One instance per
 * request, command or job. An entrance wraps its work in through() and the state before comes back afterwards, so a tool
 * that runs GraphQL inside an MCP call keeps the channel "mcp".
 */
final class ActivityContext
{
    /** Set by the scheduler for the commands it starts as processes of their own (ActivityServiceProvider). */
    public const CHANNEL_VARIABLE = 'ACTIVITY_CHANNEL';

    private ActivityOrigin $origin;

    public function __construct()
    {
        $this->origin = new ActivityOrigin(self::defaultChannel(), self::newBatchId());
    }

    public function origin(): ActivityOrigin
    {
        return $this->origin;
    }

    /** The account given to actingAs() or through(), otherwise the one that is signed in. */
    public function actor(): ActivityActor
    {
        return ActivityActor::of($this->origin->account ?? Auth::user());
    }

    /**
     * Runs the work of an entrance as a group of its own.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @param  string|null  $access  Name of the access (never a token)
     * @return T
     */
    public function through(ActivityChannel $channel, Closure $work, ?string $access = null): mixed
    {
        return $this->during(new ActivityOrigin($channel, self::newBatchId(), $access), $work);
    }

    /**
     * Runs the work of an entrance inside another one: the channel changes, the group stays.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function within(ActivityChannel $channel, Closure $work): mixed
    {
        return $this->during(new ActivityOrigin($channel, $this->origin->batchId, account: $this->origin->account), $work);
    }

    /**
     * Runs the work for an account that is not signed in, or not the one that is.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function actingAs(Authenticatable $account, Closure $work): mixed
    {
        return $this->during(new ActivityOrigin($this->origin->channel, $this->origin->batchId, $this->origin->access, $account), $work);
    }

    /**
     * Runs the work as a group of its own (an import), in the same entrance.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function batch(Closure $work): mixed
    {
        return $this->during(new ActivityOrigin($this->origin->channel, self::newBatchId(), $this->origin->access, $this->origin->account), $work);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    private function during(ActivityOrigin $origin, Closure $work): mixed
    {
        $before = $this->origin;
        $this->origin = $origin;

        try {
            return $work();
        } finally {
            $this->origin = $before;
        }
    }

    private static function defaultChannel(): ActivityChannel
    {
        if (! app()->runningInConsole()) {
            return ActivityChannel::WEB;
        }

        return ($_ENV[self::CHANNEL_VARIABLE] ?? getenv(self::CHANNEL_VARIABLE)) === ActivityChannel::SYSTEM->value
            ? ActivityChannel::SYSTEM
            : ActivityChannel::CONSOLE;
    }

    private static function newBatchId(): string
    {
        return (string) Str::ulid();
    }
}
