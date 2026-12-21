<?php

namespace App\Core\Search;

use Illuminate\Support\ServiceProvider;

/** Search of the base (starter kit): the app tags its kinds with "search.kinds". */
class SearchServiceProvider extends ServiceProvider
{
    public const string TAG = 'search.kinds';

    public function register(): void
    {
        $this->app->singleton(GlobalSearch::class, fn ($app): GlobalSearch => new GlobalSearch($app->tagged(self::TAG)));
    }
}
