<?php

namespace App\Core\Activity\Http;

use App\Core\Activity\ActivityChannel;
use App\Core\Activity\ActivityContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Every request is one group in the activity log and comes from the web app, unless its route says otherwise. */
final class RecordWebActivity
{
    public function __construct(private readonly ActivityContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->context->through(ActivityChannel::WEB, fn (): Response => $next($request));
    }
}
