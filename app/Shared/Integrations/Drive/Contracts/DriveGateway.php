<?php

namespace App\Shared\Integrations\Drive\Contracts;

use App\Shared\Integrations\Drive\DriveAccount;
use App\Shared\Integrations\Drive\DriveFile;
use App\Shared\Integrations\Drive\DriveToken;
use App\Shared\Integrations\Drive\Exceptions\DriveRequestFailed;
use App\Shared\Integrations\Drive\UploadState;

/**
 * A cloud drive that stores recordings. Business code depends on this, never on a provider.
 * Every method that calls the provider throws DriveRequestFailed (with a DriveFailure reason).
 *
 * @throws DriveRequestFailed
 */
interface DriveGateway
{
    public function configured(): bool;

    /** The provider's consent page. `$state` comes back unchanged. */
    public function authorizationUrl(string $state, string $redirectUrl): string;

    public function exchange(string $code, string $redirectUrl): DriveAccount;

    public function refresh(string $refreshToken): DriveToken;

    public function revoke(string $refreshToken): void;

    /** Id of the folder with this name inside `$parentId` (null = top level), created when missing. */
    public function ensureFolder(string $accessToken, string $name, ?string $parentId): string;

    /** False when the folder was deleted or moved to the bin. */
    public function folderExists(string $accessToken, string $folderId): bool;

    /**
     * Opens a resumable upload and returns its secret URL: whoever has it can send this one file, nothing
     * else. `$origin` is the web app the browser will upload from.
     */
    public function startUpload(string $accessToken, string $reference, string $name, string $mimeType, string $folderId, string $origin): string;

    /** How far an upload is; null when the upload URL no longer works. */
    public function uploadState(string $uploadUrl): ?UploadState;

    public function file(string $accessToken, string $fileId): ?DriveFile;

    /** A finished file of ours, by the reference it was uploaded with. */
    public function findFile(string $accessToken, string $reference): ?DriveFile;
}
