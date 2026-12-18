<?php

namespace App\Modules\Organization\Http\Concerns;

use App\Models\User;
use App\Modules\Organization\Models\Organization;
use App\Modules\Organization\Models\OrganizationMember;
use Illuminate\Http\Request;

/** For controllers behind the "organization" middleware: the current organization and member. */
trait InteractsWithOrganization
{
    protected function membership(Request $request): OrganizationMember
    {
        /** @var OrganizationMember */
        return $request->attributes->get('membership');
    }

    protected function organization(Request $request): Organization
    {
        return $this->membership($request)->organization;
    }

    protected function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
