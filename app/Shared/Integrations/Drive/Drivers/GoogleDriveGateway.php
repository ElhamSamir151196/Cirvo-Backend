<?php

namespace App\Shared\Integrations\Drive\Drivers;

use App\Shared\Integrations\Drive\Contracts\DriveGateway;
use App\Shared\Integrations\Drive\DriveAccount;
use App\Shared\Integrations\Drive\DriveFailure;
use App\Shared\Integrations\Drive\DriveFile;
use App\Shared\Integrations\Drive\DriveToken;
use App\Shared\Integrations\Drive\Exceptions\DriveRequestFailed;
use App\Shared\Integrations\Drive\UploadState;
use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Google Drive API v3 with the `drive.file` scope: we only ever see files and folders this app made,
 * never the rest of the account's Drive. Uploads are resumable
 * (https://developers.google.com/workspace/drive/api/guides/manage-uploads#resumable).
 */
final class GoogleDriveGateway implements DriveGateway
{
    public const FILE_SCOPE = 'https://www.googleapis.com/auth/drive.file';

    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';

    private const FILES_URL = 'https://www.googleapis.com/drive/v3/files';

    private const UPLOAD_URL = 'https://www.googleapis.com/upload/drive/v3/files';

    private const FOLDER = 'application/vnd.google-apps.folder';

    /**
     * @param  array{client_id?: ?string, client_secret?: ?string, timeout?: int}  $config
     */
    public function __construct(private readonly Http $http, private readonly array $config) {}

    public function configured(): bool
    {
        return filled($this->config['client_id'] ?? null) && filled($this->config['client_secret'] ?? null);
    }

    public function authorizationUrl(string $state, string $redirectUrl): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => $this->config['client_id'],
            'redirect_uri' => $redirectUrl,
            'response_type' => 'code',
            'scope' => 'openid email '.self::FILE_SCOPE,
            // A refresh token is only sent with offline access and a fresh consent.
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
        ]);
    }

    public function exchange(string $code, string $redirectUrl): DriveAccount
    {
        $response = $this->send(fn (PendingRequest $http) => $http->asForm()->post(self::TOKEN_URL, [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUrl,
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
        ]));

        // The consent page lets people untick the Drive permission.
        if (! in_array(self::FILE_SCOPE, explode(' ', (string) $response->json('scope')), true) || blank($response->json('refresh_token'))) {
            throw new DriveRequestFailed(DriveFailure::Denied, 'Google did not grant access to Drive files.');
        }

        return new DriveAccount($this->email((string) $response->json('id_token')), (string) $response->json('refresh_token'), $this->token($response));
    }

    public function refresh(string $refreshToken): DriveToken
    {
        return $this->token($this->send(fn (PendingRequest $http) => $http->asForm()->post(self::TOKEN_URL, [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
            'client_id' => $this->config['client_id'],
            'client_secret' => $this->config['client_secret'],
        ])));
    }

    public function revoke(string $refreshToken): void
    {
        $this->send(fn (PendingRequest $http) => $http->asForm()->post(self::REVOKE_URL, ['token' => $refreshToken]));
    }

    public function ensureFolder(string $accessToken, string $name, ?string $parentId): string
    {
        $response = $this->send(fn (PendingRequest $http) => $http->withToken($accessToken)->get(self::FILES_URL, [
            'q' => sprintf("name = '%s' and '%s' in parents and mimeType = '%s' and trashed = false", $this->escape($name), $parentId ?? 'root', self::FOLDER),
            'orderBy' => 'createdTime',
            'pageSize' => 1,
            'fields' => 'files(id)',
        ]));

        return $response->json('files.0.id') ?? $this->makeFolder($accessToken, $name, $parentId);
    }

    public function folderExists(string $accessToken, string $folderId): bool
    {
        $response = $this->send(
            fn (PendingRequest $http) => $http->withToken($accessToken)->get(self::FILES_URL.'/'.$folderId, ['fields' => 'id,trashed']),
            [404],
        );

        return $response->ok() && $response->json('trashed') !== true;
    }

    public function startUpload(string $accessToken, string $reference, string $name, string $mimeType, string $folderId, string $origin): string
    {
        $response = $this->send(fn (PendingRequest $http) => $http->withToken($accessToken)
            // Google answers later requests to the upload URL with CORS headers for the origin given here.
            ->withHeaders(['Origin' => $origin, 'X-Upload-Content-Type' => $mimeType])
            ->post(self::UPLOAD_URL.'?uploadType=resumable&fields=id', [
                'name' => $name,
                'mimeType' => $mimeType,
                'parents' => [$folderId],
                'appProperties' => ['cirvo_recording' => $reference],
            ]));

        $url = $response->header('Location');
        if (! str_starts_with($url, 'https://www.googleapis.com/')) {
            throw new DriveRequestFailed(DriveFailure::Temporary, 'Google did not return an upload URL.');
        }

        return $url;
    }

    public function uploadState(string $uploadUrl): ?UploadState
    {
        $response = $this->send(
            fn (PendingRequest $http) => $http->withHeaders(['Content-Range' => 'bytes */*'])->withBody('', 'application/octet-stream')->put($uploadUrl),
            [308, 400, 404, 410],
        );

        if ($response->successful()) {
            return new UploadState(0, true, $response->json('id'));
        }
        if ($response->status() !== 308) {
            return null;
        }

        // "bytes=0-1048575"; no header while nothing has arrived.
        return new UploadState(preg_match('/-(\d+)$/', $response->header('Range'), $match) === 1 ? (int) $match[1] + 1 : 0, false);
    }

    public function file(string $accessToken, string $fileId): ?DriveFile
    {
        $response = $this->send(
            fn (PendingRequest $http) => $http->withToken($accessToken)->get(self::FILES_URL.'/'.$fileId, ['fields' => 'id,webViewLink,size']),
            [404],
        );

        return $response->ok() ? $this->toFile($response->json()) : null;
    }

    public function findFile(string $accessToken, string $reference): ?DriveFile
    {
        $file = $this->send(fn (PendingRequest $http) => $http->withToken($accessToken)->get(self::FILES_URL, [
            'q' => sprintf("appProperties has { key='cirvo_recording' and value='%s' } and trashed = false", $this->escape($reference)),
            'pageSize' => 1,
            'fields' => 'files(id,webViewLink,size)',
        ]))->json('files.0');

        return $file === null ? null : $this->toFile($file);
    }

    /** @param  array{id: string, webViewLink: string, size?: string}  $file */
    private function toFile(array $file): DriveFile
    {
        return new DriveFile($file['id'], $file['webViewLink'], isset($file['size']) ? (int) $file['size'] : null);
    }

    private function makeFolder(string $accessToken, string $name, ?string $parentId): string
    {
        return (string) $this->send(fn (PendingRequest $http) => $http->withToken($accessToken)->post(self::FILES_URL.'?fields=id', [
            'name' => $name,
            'mimeType' => self::FOLDER,
            'parents' => [$parentId ?? 'root'],
        ]))->json('id');
    }

    /**
     * @param  Closure(PendingRequest): Response  $request
     * @param  list<int>  $accepted  error codes the caller handles
     */
    private function send(Closure $request, array $accepted = []): Response
    {
        try {
            $response = $request($this->http->timeout((int) ($this->config['timeout'] ?? 15))->acceptJson()->withoutRedirecting());
        } catch (ConnectionException $exception) {
            throw new DriveRequestFailed(DriveFailure::Temporary, 'Google could not be reached: '.$exception->getMessage(), $exception);
        }

        if ($response->successful() || in_array($response->status(), $accepted, true)) {
            return $response;
        }

        $error = $response->json('error');
        $code = is_array($error) ? (string) ($error['errors'][0]['reason'] ?? $error['status'] ?? '') : (string) $error;
        $reason = match (true) {
            // Our own client id or secret is wrong: connecting again won't help.
            $code === 'invalid_client' => DriveFailure::Denied,
            $code === 'invalid_grant', $response->status() === 401 => DriveFailure::Revoked,
            in_array($code, ['storageQuotaExceeded', 'teamDriveFileLimitExceeded'], true) => DriveFailure::Full,
            $response->status() === 429, $response->serverError(), str_contains(strtolower($code), 'ratelimit') => DriveFailure::Temporary,
            default => DriveFailure::Denied,
        };

        // Mostly a setup mistake (client secret, API not enabled): say what Google answered, without any token.
        if ($reason === DriveFailure::Denied) {
            Log::warning('Google Drive refused a request.', ['status' => $response->status(), 'reason' => $code]);
        }

        throw new DriveRequestFailed($reason, "Google Drive request failed: HTTP {$response->status()} {$code}");
    }

    private function token(Response $response): DriveToken
    {
        return new DriveToken((string) $response->json('access_token'), Carbon::now()->addSeconds((int) $response->json('expires_in', 3600)));
    }

    /** The ID token comes straight from Google over TLS, so its signature needs no check here. */
    private function email(string $idToken): string
    {
        $payload = json_decode((string) base64_decode(strtr(explode('.', $idToken)[1] ?? '', '-_', '+/')), true);

        return is_array($payload) ? (string) ($payload['email'] ?? '') : '';
    }

    private function escape(string $value): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $value);
    }
}
