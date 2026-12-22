<?php

namespace App\Modules\Recording\Services;

use App\Modules\Organization\Models\Organization;
use App\Modules\Recording\Enums\DriveStatus;
use App\Modules\Recording\Exceptions\DriveNotConnected;
use App\Modules\Recording\Models\DriveConnection;
use App\Shared\Integrations\Drive\Contracts\DriveGateway;
use App\Shared\Integrations\Drive\DriveFailure;
use App\Shared\Integrations\Drive\Exceptions\DriveRequestFailed;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Calls to the organization's Drive: fresh access tokens, the connection's state after failures, and the
 * folder a recording belongs in ({root} / {organization} / {year} / {month}).
 */
final class DriveAccess
{
    public function __construct(private readonly DriveGateway $drive) {}

    /** The working connection of the current organization. */
    public function connection(): DriveConnection
    {
        $connection = DriveConnection::query()->first();
        if ($connection === null || $connection->status === DriveStatus::Expired) {
            throw new DriveNotConnected;
        }

        return $connection;
    }

    /**
     * Runs `$call` with a valid access token and records on the connection how it went.
     *
     * @template T
     *
     * @param  Closure(string): T  $call
     * @return T
     */
    public function call(DriveConnection $connection, Closure $call): mixed
    {
        try {
            $result = $call($this->token($connection));
        } catch (DriveRequestFailed $failure) {
            $status = match ($failure->reason) {
                DriveFailure::Revoked => DriveStatus::Expired,
                DriveFailure::Full, DriveFailure::Denied => DriveStatus::Error,
                DriveFailure::Temporary => $connection->status,
            };
            $connection->forceFill(['status' => $status])->save();

            throw $failure;
        }

        if ($connection->status !== DriveStatus::Connected) {
            $connection->forceFill(['status' => DriveStatus::Connected])->save();
        }

        return $result;
    }

    /** Must run inside `call()`. */
    public function folderFor(DriveConnection $connection, string $token, Organization $organization, Carbon $date): string
    {
        // One at a time per organization, so two uploads don't create the same folder twice.
        return Cache::lock('drive-folders:'.$connection->id, 60)->block(30, function () use ($connection, $token, $organization, $date): string {
            $connection->refresh();
            if ($connection->folder_id === null || ! $this->drive->folderExists($token, $connection->folder_id)) {
                $connection->forceFill(['folder_id' => $this->drive->ensureFolder($token, $connection->folder_name, null)])->save();
            }

            $folder = (string) $connection->folder_id;
            $local = $date->copy()->setTimezone($organization->timezone);
            foreach ([$organization->name, $local->format('Y'), $local->format('m')] as $name) {
                $folder = $this->drive->ensureFolder($token, $name, $folder);
            }

            return $folder;
        });
    }

    private function token(DriveConnection $connection): string
    {
        if ($connection->access_token !== null && $connection->access_token_expires_at?->gt(now()->addMinutes(2))) {
            return $connection->access_token;
        }

        $token = $this->drive->refresh($connection->refresh_token);
        $connection->forceFill(['access_token' => $token->value, 'access_token_expires_at' => $token->expiresAt])->save();

        return $token->value;
    }
}
