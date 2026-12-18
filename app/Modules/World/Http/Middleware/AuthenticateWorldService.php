<?php

namespace App\Modules\World\Http\Middleware;

use App\Modules\World\Exceptions\WorldUnavailable;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Internal routes called by the world server only: `Authorization: Bearer {WORLD_SERVICE_KEY}`. */
final class AuthenticateWorldService
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) config('services.world.service_key');
        if ($key === '') {
            throw new WorldUnavailable;
        }

        if (! hash_equals($key, (string) $request->bearerToken())) {
            throw new AuthenticationException;
        }

        return $next($request);
    }
}
