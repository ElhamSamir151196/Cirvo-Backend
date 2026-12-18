<?php

namespace App\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the response language from the `Accept-Language` header (ar | en).
 * Falls back to the app locale. Echoes the chosen language in `Content-Language`.
 */
final class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = self::apply($request);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);

        return $response;
    }

    /**
     * Resolve and set the locale for a request. Also used by the exception renderer,
     * because errors such as 404 happen before any route middleware runs.
     */
    public static function apply(Request $request): string
    {
        /** @var array<int, string> $supported */
        $supported = config('app.supported_locales', ['en']);

        $locale = $request->getPreferredLanguage($supported) ?? config('app.locale');

        app()->setLocale($locale);

        return $locale;
    }
}
