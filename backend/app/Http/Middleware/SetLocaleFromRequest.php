<?php

namespace App\Http\Middleware;

use App\Core\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Answers in the language the frontend asks for (Accept-Language): the best match of the languages people may choose
 * (Locales), "fr-CH" finds "fr". When none matches, the default of the list applies, as in the frontend. A language without
 * texts answers in English. Without the header the app locale (APP_LOCALE) applies. Mails about a project use the project's
 * language instead (see notifications).
 */
class SetLocaleFromRequest
{
    public function __construct(private readonly Locales $locales) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->headers->has('Accept-Language')) {
            // Without a match it returns the first one.
            $preferred = $request->getPreferredLanguage([$this->locales->default()->code, ...$this->locales->availableCodes()]);

            if ($preferred !== null) {
                app()->setLocale($preferred);
            }
        }

        return $next($request);
    }
}
