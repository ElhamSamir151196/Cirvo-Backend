<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Laravel\Sanctum\PersonalAccessToken as SanctumPersonalAccessToken;

/**
 * Sanctum token with a UUID primary key (plain-text token format: "{uuid}|{secret}").
 */
class PersonalAccessToken extends SanctumPersonalAccessToken
{
    use HasUuids;
}
