<?php

namespace App\Modules\Auth\Http\Resources;

use App\Modules\Auth\DTOs\IssuedToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Login response. Clients send `Authorization: Bearer {token}` on every later request.
 *
 * @property IssuedToken $resource
 */
final class AccessTokenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'token' => $this->resource->plainTextToken,
            'token_type' => 'Bearer',
            'expires_at' => $this->resource->accessToken->expires_at?->toIso8601String(),
            'session_id' => $this->resource->accessToken->id,
            'user' => (new AuthUserResource($this->resource->user))->resolve($request),
        ];
    }
}
