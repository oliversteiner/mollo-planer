<?php

use App\Core\Identity\Http\Middleware\EnsureStrongAuthenticationForOAuth;
use App\Http\Middleware\EndDeactivatedSession;
use App\Http\Middleware\ProtectAccountSecurityRoutes;
use App\Http\Middleware\RedirectIfStronglyAuthenticated;
use App\Http\Middleware\SetLocaleFromRequest;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SetLocaleFromRequest::class);
        $middleware->web(append: [EndDeactivatedSession::class, ProtectAccountSecurityRoutes::class]);
        // Before "auth", which Laravel sorts ahead of everything that was appended: a deactivated person must not pass it.
        $middleware->prependToPriorityList(before: AuthenticatesRequests::class, prepend: EndDeactivatedSession::class);
        // Login routes accept a session that still lacks the second factor.
        $middleware->alias(['guest' => RedirectIfStronglyAuthenticated::class]);
        // A guest at the authorization page of the OAuth server goes to the login of the frontend and comes back.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('oauth/*') && ! $request->expectsJson()
            ? EnsureStrongAuthenticationForOAuth::loginUrl($request)
            : null);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
