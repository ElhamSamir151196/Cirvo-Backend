<?php

use App\Modules\Organization\Http\Middleware\ResolveOrganization;
use App\Shared\Exceptions\ApiExceptionRenderer;
use App\Shared\Http\Middleware\ForceJsonResponse;
use App\Shared\Http\Middleware\SetLocale;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        // API routes live inside each module: app/Modules/{Name}/Routes/api.php (mounted at /api/v1)
    )
    // Realtime (Reverb): private channels authorize like the API, with the bearer token and the tenant header.
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['prefix' => 'api/v1', 'middleware' => ['api', 'auth:sanctum', 'organization']])
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a reverse proxy (production: Caddy) trust its X-Forwarded-* headers, so rate limits
        // see the visitor's IP and URLs use https. Comma-separated IPs/ranges or "*"; empty = trust none.
        $proxies = (string) env('TRUSTED_PROXIES', '');

        if ($proxies !== '') {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // Order matters (Chain of Responsibility): force JSON first, then pick the language.
        $middleware->api(prepend: [
            ForceJsonResponse::class,
            SetLocale::class,
        ]);

        // The tenant must be known right after authentication: before route-model binding
        // (tenant-scoped models resolve inside the organization) and before `can:` checks
        // (roles/permissions are per organization).
        $middleware->appendToPriorityList(
            AuthenticatesRequests::class,
            ResolveOrganization::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(new ApiExceptionRenderer);
    })->create();
