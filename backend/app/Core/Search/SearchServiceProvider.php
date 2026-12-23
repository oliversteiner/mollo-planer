<?php

namespace App\Core\Search;

use Illuminate\Support\ServiceProvider;

/** Search of the base (starter kit): the app tags its kinds with "search.kinds". */
class SearchServiceProvider extends ServiceProvider
{
    public const string TAG = 'search.kinds';

    public function register(): void
    {
        // Scoped, not singleton: the kinds keep per-request state (the trash rights), which must not outlive a request.
        $this->app->scoped(GlobalSearch::class, fn ($app): GlobalSearch => new GlobalSearch($app->tagged(self::TAG)));
    }
}
