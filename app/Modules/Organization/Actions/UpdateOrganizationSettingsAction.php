<?php

namespace App\Modules\Organization\Actions;

use App\Models\User;
use App\Modules\Audit\Enums\AuditAction;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Organization\DTOs\OrganizationSettings;
use App\Modules\Organization\Models\Organization;
use Illuminate\Support\Facades\DB;

/** Saves preferences and writes ONE audit entry listing only the values that really changed. */
final class UpdateOrganizationSettingsAction
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $changes  validated input (UpdateOrganizationSettingsRequest)
     */
    public function execute(Organization $organization, array $changes, User $actor): OrganizationSettings
    {
        return DB::transaction(function () use ($organization, $changes, $actor): OrganizationSettings {
            /** @var Organization $organization */
            $organization = Organization::query()->lockForUpdate()->findOrFail($organization->id);
            $before = OrganizationSettings::fromOrganization($organization);

            $stored = $organization->settings ?? [];

            foreach (['attendance', 'preferences'] as $group) {
                if (isset($changes[$group])) {
                    $stored[$group] = [...$before->{$group}, ...$changes[$group]];
                }
            }

            $organization->fill(array_intersect_key($changes, array_flip(['name', 'timezone', 'locale'])));
            $organization->settings = $stored;
            $organization->save();

            $after = OrganizationSettings::fromOrganization($organization);
            [$old, $new] = $this->diff($before->flatten(), $after->flatten());

            if ($new !== []) {
                $this->audit->record(AuditAction::SettingsUpdated, $organization, $organization->name, $old, $new, actor: $actor);
            }

            return $after;
        });
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function diff(array $before, array $after): array
    {
        $old = [];
        $new = [];

        foreach ($after as $key => $value) {
            if (($before[$key] ?? null) !== $value) {
                $old[$key] = $before[$key] ?? null;
                $new[$key] = $value;
            }
        }

        return [$old, $new];
    }
}
