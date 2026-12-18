<?php

namespace App\Shared\Http\Controllers;

use App\Shared\Http\Responses\ApiResponse;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;

/**
 * Base controller for every versioned API controller.
 *
 * Rule: controllers stay thin — validate (FormRequest) → build DTO → call an Action → return a Resource.
 */
abstract class ApiController
{
    use AuthorizesRequests;

    /**
     * @param  array<string, mixed>  $meta
     */
    protected function ok(mixed $data = null, ?string $message = null, array $meta = []): JsonResponse
    {
        return ApiResponse::success($data, $message, meta: $meta);
    }

    protected function created(mixed $data = null, ?string $message = null): JsonResponse
    {
        return ApiResponse::created($data, $message);
    }

    protected function noContent(): JsonResponse
    {
        return ApiResponse::noContent();
    }
}
