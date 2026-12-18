<?php

namespace App\Shared\Exceptions;

use App\Shared\Http\Middleware\SetLocale;
use App\Shared\Http\Responses\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Converts any exception thrown under /api/* into the standard error envelope
 * with a stable `code` and a translated `message` (Arabic / English).
 */
final class ApiExceptionRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null; // let Laravel handle non-API routes normally
        }

        $locale = SetLocale::apply($request);

        $response = match (true) {
            $e instanceof ValidationException => ApiResponse::error(
                __('api.errors.validation'), 'validation_error', 422, $e->errors()
            ),
            $e instanceof AuthenticationException => ApiResponse::error(
                __('api.errors.unauthenticated'), 'unauthenticated', 401
            ),
            $e instanceof AuthorizationException,
            $e instanceof AccessDeniedHttpException => $this->forbidden($e),
            $e instanceof ModelNotFoundException,
            $e instanceof NotFoundHttpException => ApiResponse::error(
                __('api.errors.not_found'), 'not_found', 404
            ),
            $e instanceof MethodNotAllowedHttpException => ApiResponse::error(
                __('api.errors.method_not_allowed'), 'method_not_allowed', 405
            ),
            $e instanceof ThrottleRequestsException => ApiResponse::error(
                __('api.errors.too_many_requests'), 'too_many_requests', 429
            ),
            $e instanceof BusinessException => ApiResponse::error(
                $e->getMessage(), $e->errorCode(), $e->status()
            ),
            $e instanceof HttpExceptionInterface => ApiResponse::error(
                $e->getMessage() !== '' ? $e->getMessage() : __('api.errors.server'),
                'http_error',
                $e->getStatusCode()
            ),
            default => ApiResponse::error(
                config('app.debug') ? $e->getMessage() : __('api.errors.server'), 'server_error', 500
            ),
        };

        $response->headers->set('Content-Language', $locale);

        return $response;
    }

    /**
     * 403. A policy may explain the denial: Response::deny(__('...'), 'machine_code').
     * Its message and code are passed through; otherwise the generic "forbidden" is used.
     */
    private function forbidden(Throwable $e): JsonResponse
    {
        $authorization = $e instanceof AuthorizationException ? $e : $e->getPrevious();
        $message = __('api.errors.forbidden');
        $code = 'forbidden';

        if ($authorization instanceof AuthorizationException) {
            $custom = $authorization->getMessage();
            $message = $custom !== '' && $custom !== 'This action is unauthorized.' ? $custom : $message;
            $code = is_string($authorization->getCode()) && $authorization->getCode() !== '' ? $authorization->getCode() : $code;
        }

        return ApiResponse::error($message, $code, 403);
    }
}
