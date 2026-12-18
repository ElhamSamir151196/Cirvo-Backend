<?php

namespace App\Modules\SuperAdmin\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Platform-operator routes only (route alias "super_admin"). Must run after auth:sanctum. */
final class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isSuperAdmin()) {
            throw new AuthorizationException;
        }

        return $next($request);
    }
}
