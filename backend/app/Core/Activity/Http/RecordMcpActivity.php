<?php

namespace App\Core\Activity\Http;

use App\Core\Activity\ActivityChannel;
use App\Core\Activity\ActivityContext;
use App\Core\Identity\OAuthUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Passport;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Changes of this request come over MCP. Notes the name of the access, never the token. Runs after the authentication of
 * the route; the tools run GraphQL inside the app and so keep this channel.
 */
final class RecordMcpActivity
{
    public function __construct(private readonly ActivityContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $this->context->through(ActivityChannel::MCP, fn (): Response => $next($request), $this->accessName($request));
    }

    /** The name of the personal access token, or of the client of the OAuth token. */
    private function accessName(Request $request): ?string
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            return $token->name;
        }

        $holder = Auth::guard('oauth')->user();
        $token = $holder instanceof OAuthUser ? $holder->currentAccessToken() : null;

        return $token instanceof AccessToken
            ? Passport::client()->newQuery()->whereKey($token->oauth_client_id)->value('name')
            : null;
    }
}
