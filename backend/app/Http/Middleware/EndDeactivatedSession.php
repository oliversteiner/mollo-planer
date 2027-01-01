<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ends what a deactivated person still has open (Auftrag 111). Deactivating deletes the sessions already; this holds when
 * one is left, for example because the sessions are not in the database. On the web routes the person goes on as a guest,
 * the GraphQL route (it has found its user already) answers like to a guest.
 */
class EndDeactivatedSession
{
    public function handle(Request $request, Closure $next, string $mode = 'guest'): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isDeactivated()) {
            return $next($request);
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return $mode === 'guest'
            ? $next($request)
            : response()->json(['errors' => [['message' => 'Unauthenticated.']]], Response::HTTP_UNAUTHORIZED);
    }
}
