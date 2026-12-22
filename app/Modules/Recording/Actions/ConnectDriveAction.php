<?php

namespace App\Modules\Recording\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Recording\Enums\DriveStatus;
use App\Modules\Recording\Enums\RecordingStatus;
use App\Modules\Recording\Exceptions\DriveFailed;
use App\Modules\Recording\Exceptions\DriveNotConfigured;
use App\Modules\Recording\Exceptions\DriveStateInvalid;
use App\Modules\Recording\Models\DriveConnection;
use App\Modules\Recording\Models\Recording;
use App\Shared\Integrations\Drive\Contracts\DriveGateway;
use App\Shared\Integrations\Drive\Exceptions\DriveRequestFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Connects the organization's Google Drive (OAuth 2.0). `start` gives the consent page; Google sends the
 * admin back to the web app with a code, and the same admin finishes with it. The state is single use and
 * tied to that admin and organization, so nobody can slip in an answer from another account.
 */
final class ConnectDriveAction
{
    public const STATE_MINUTES = 15;

    public function __construct(private readonly DriveGateway $drive, private readonly AuditLogger $audit) {}

    public function start(User $admin, string $organizationId): string
    {
        if (! $this->drive->configured()) {
            throw new DriveNotConfigured;
        }

        $state = Str::random(48);
        Cache::put($this->key($state), $admin->id.'|'.$organizationId, now()->addMinutes(self::STATE_MINUTES));

        return $this->drive->authorizationUrl($state, (string) config('drive.redirect_url'));
    }

    public function finish(User $admin, string $organizationId, string $state, string $code): DriveConnection
    {
        if (Cache::pull($this->key($state)) !== $admin->id.'|'.$organizationId) {
            throw new DriveStateInvalid;
        }

        try {
            $account = $this->drive->exchange($code, (string) config('drive.redirect_url'));
        } catch (DriveRequestFailed $failure) {
            throw new DriveFailed($failure->reason);
        }

        return DB::transaction(function () use ($account, $admin): DriveConnection {
            $connection = DriveConnection::query()->lockForUpdate()->first() ?? new DriveConnection(['folder_name' => config('drive.root_folder')]);

            // Folders and unfinished uploads belong to the account they were made in.
            if ($connection->email !== $account->email) {
                $connection->folder_id = null;
                Recording::query()->where('status', '!=', RecordingStatus::Uploaded)->update(['upload_url' => null, 'uploaded_bytes' => 0]);
            }

            $connection->fill([
                'email' => $account->email,
                'refresh_token' => $account->refreshToken,
                'access_token' => $account->token->value,
                'access_token_expires_at' => $account->token->expiresAt,
                'status' => DriveStatus::Connected,
                'connected_by' => $admin->id,
            ])->save();

            $this->audit->record(AuditAction::DriveConnected, $connection, $account->email, actor: $admin);

            return $connection;
        });
    }

    private function key(string $state): string
    {
        return 'drive-connect:'.hash('sha256', $state);
    }
}
