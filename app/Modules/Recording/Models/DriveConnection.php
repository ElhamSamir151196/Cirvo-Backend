<?php

namespace App\Modules\Recording\Models;

use App\Modules\Recording\Enums\DriveStatus;
use App\Shared\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * The Google account an organization's recordings go to. Tokens are encrypted and never leave the server.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $email
 * @property string $refresh_token
 * @property ?string $access_token
 * @property ?Carbon $access_token_expires_at
 * @property string $folder_name
 * @property ?string $folder_id
 * @property DriveStatus $status
 * @property ?string $connected_by
 */
#[Fillable(['email', 'refresh_token', 'access_token', 'access_token_expires_at', 'folder_name', 'folder_id', 'status', 'connected_by'])]
class DriveConnection extends Model
{
    use BelongsToOrganization, HasUuids;

    /** @var list<string> */
    protected $hidden = ['refresh_token', 'access_token'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted',
            'access_token' => 'encrypted',
            'access_token_expires_at' => 'datetime',
            'status' => DriveStatus::class,
        ];
    }
}
