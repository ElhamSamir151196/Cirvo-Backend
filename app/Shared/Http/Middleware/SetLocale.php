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
        /** @var array<int, string> $supported */
        $supported = config('app.supported_locales', ['en']);

        $locale = $request->getPreferredLanguage($supported) ?? config('app.locale');

        app()->setLocale($locale);

        $response = $next($request);
        $response->headers->set('Content-Language', $locale);

        return $response;
    }
}
