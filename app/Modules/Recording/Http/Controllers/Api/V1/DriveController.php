<?php

namespace App\Modules\Recording\Http\Controllers\Api\V1;

use App\Modules\Organization\Enums\Permission;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Recording\Actions\ConnectDriveAction;
use App\Modules\Recording\Actions\ManageDriveAction;
use App\Modules\Recording\Models\DriveConnection;
use App\Modules\Recording\Services\DriveAccess;
use App\Shared\Http\Controllers\ApiController;
use App\Shared\Integrations\Drive\Contracts\DriveGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The Google Drive an organization keeps its recordings in.
 *
 * @tags Recordings
 */
final class DriveController extends ApiController
{
    use InteractsWithOrganization;

    public function __construct(private readonly DriveGateway $drive) {}

    /**
     * Connection state: `available` (this installation can connect a Drive), `status` (`connected`,
     * `expired`, `error`, or null when none is connected), the folder new recordings go to, and the
     * account's `email` (admins only). Requires `recordings.view`.
     */
    public function show(Request $request): JsonResponse
    {
        return $this->ok($this->present($request, DriveConnection::query()->first()));
    }

    /** Google's consent page. Afterwards Google returns to the web app's `/app/drive/callback`. Requires `settings.manage`. */
    public function connect(Request $request, ConnectDriveAction $connect): JsonResponse
    {
        return $this->ok(['url' => $connect->start($this->actor($request), $this->organization($request)->id)]);
    }

    /** Finish connecting with the `code` and `state` Google returned; the same admin has to do it. */
    public function callback(Request $request, ConnectDriveAction $connect): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:2048'], 'state' => ['required', 'string', 'max:128']]);
        $connection = $connect->finish($this->actor($request), $this->organization($request)->id, $data['state'], $data['code']);

        return $this->ok($this->present($request, $connection), __('api.recordings.connected'));
    }

    /** Use another folder for new recordings (created when missing). */
    public function update(Request $request, DriveAccess $access, ManageDriveAction $manage): JsonResponse
    {
        $data = $request->validate(['folder' => ['required', 'string', 'max:120']]);

        return $this->ok($this->present($request, $manage->changeFolder($access->connection(), $data['folder'], $this->actor($request))), __('api.recordings.folder_changed'));
    }

    /** Disconnect. Files stay in Drive; recordings not uploaded yet wait as `pending`. */
    public function destroy(Request $request, ManageDriveAction $manage): JsonResponse
    {
        $connection = DriveConnection::query()->first();
        if ($connection !== null) {
            $manage->disconnect($connection, $this->actor($request));
        }

        return $this->ok($this->present($request, null), __('api.recordings.disconnected'));
    }

    /** @return array{available: bool, status: ?string, folder: ?string, email?: ?string} */
    private function present(Request $request, ?DriveConnection $connection): array
    {
        return [
            'available' => $this->drive->configured(),
            'status' => $connection?->status->value,
            'folder' => $connection === null ? null : $connection->folder_name.' / '.$this->organization($request)->name,
            'folder_name' => $connection?->folder_name,
            ...$this->actor($request)->can(Permission::SettingsManage->value) ? ['email' => $connection?->email] : [],
        ];
    }
}
