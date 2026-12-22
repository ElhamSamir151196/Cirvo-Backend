<?php

namespace App\Modules\Recording\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Recording\Enums\RecordingStatus;
use App\Modules\Recording\Exceptions\DriveFailed;
use App\Modules\Recording\Models\DriveConnection;
use App\Modules\Recording\Models\Recording;
use App\Modules\Recording\Services\DriveAccess;
use App\Shared\Integrations\Drive\Contracts\DriveGateway;
use App\Shared\Integrations\Drive\Exceptions\DriveRequestFailed;
use Illuminate\Support\Facades\DB;

final class ManageDriveAction
{
    public function __construct(private readonly DriveGateway $drive, private readonly DriveAccess $access, private readonly AuditLogger $audit) {}

    /** New recordings go to a folder with this name (made when missing); existing files stay where they are. */
    public function changeFolder(DriveConnection $connection, string $name, User $admin): DriveConnection
    {
        $before = $connection->folder_name;

        try {
            $id = $this->access->call($connection, fn (string $token) => $this->drive->ensureFolder($token, $name, null));
        } catch (DriveRequestFailed $failure) {
            throw new DriveFailed($failure->reason);
        }

        return DB::transaction(function () use ($connection, $name, $id, $before, $admin): DriveConnection {
            $connection->forceFill(['folder_name' => $name, 'folder_id' => $id])->save();
            $this->audit->record(AuditAction::DriveFolderChanged, $connection, $connection->email, ['folder' => $before], ['folder' => $name], actor: $admin);

            return $connection;
        });
    }

    /** Recordings not uploaded yet wait as "pending" until a Drive is connected again. Files stay in Drive. */
    public function disconnect(DriveConnection $connection, User $admin): void
    {
        try {
            $this->drive->revoke($connection->refresh_token);
        } catch (DriveRequestFailed) {
            // Already revoked, or Google is unreachable: our copy of the access is deleted either way.
        }

        DB::transaction(function () use ($connection, $admin): void {
            $connection->delete();
            Recording::query()->where('status', '!=', RecordingStatus::Uploaded)->update(['upload_url' => null, 'uploaded_bytes' => 0]);
            Recording::query()->whereIn('status', [RecordingStatus::Uploading, RecordingStatus::Retrying, RecordingStatus::Failed])
                ->update(['status' => RecordingStatus::Pending, 'error' => null]);
            $this->audit->record(AuditAction::DriveDisconnected, $connection, $connection->email, actor: $admin);
        });
    }
}
