<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

/*
 * Private broadcast channels. Clients authorize at POST /api/v1/broadcasting/auth with their bearer token
 * and X-Organization header. Module channels (e.g. conversations.{id}) are registered by their module.
 */

// Events for one person (e.g. "someone started a conversation with you").
Broadcast::channel('users.{id}', fn (User $user, string $id): bool => $user->id === $id);
