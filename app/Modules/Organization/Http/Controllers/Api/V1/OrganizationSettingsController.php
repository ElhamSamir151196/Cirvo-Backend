<?php

namespace App\Modules\Organization\Http\Controllers\Api\V1;

use App\Modules\Organization\Actions\UpdateOrganizationSettingsAction;
use App\Modules\Organization\DTOs\OrganizationSettings;
use App\Modules\Organization\Http\Concerns\InteractsWithOrganization;
use App\Modules\Organization\Http\Requests\UpdateOrganizationSettingsRequest;
use App\Shared\Http\Controllers\ApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @tags Organization settings
 */
final class OrganizationSettingsController extends ApiController
{
    use InteractsWithOrganization;

    /** Current preferences (defaults filled in). Requires `settings.manage`. */
    public function show(Request $request): JsonResponse
    {
        return $this->ok(OrganizationSettings::fromOrganization($this->organization($request))->toArray());
    }

    /** Update preferences; send only the fields that change. Requires `settings.manage`. */
    public function update(UpdateOrganizationSettingsRequest $request, UpdateOrganizationSettingsAction $action): JsonResponse
    {
        $settings = $action->execute($this->organization($request), $request->changes(), $this->actor($request));

        return $this->ok($settings->toArray(), __('api.settings.updated'));
    }
}
