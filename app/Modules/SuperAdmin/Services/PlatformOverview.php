<?php

namespace App\Modules\SuperAdmin\Services;

use App\Models\User;
use App\Modules\Contact\Enums\ContactMessageStatus;
use App\Modules\Contact\Models\ContactMessage;
use App\Modules\Organization\Enums\OrganizationStatus;
use App\Modules\Organization\Models\Organization;
use App\Shared\Enums\UserStatus;

/**
 * Numbers for the platform operator's home screen. Counts only: no customer content.
 */
final class PlatformOverview
{
    /**
     * @return array{
     *     organizations: array<string, int>,
     *     users: array{total: int, active: int, suspended: int, new_last_7_days: int},
     *     contact_messages: array{new: int},
     * }
     */
    public function get(): array
    {
        $organizations = Organization::query()->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        // Every status is present, also when no company has it.
        $byStatus = [];
        foreach (OrganizationStatus::cases() as $status) {
            $byStatus[$status->value] = (int) ($organizations[$status->value] ?? 0);
        }

        $users = User::query()->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'organizations' => ['total' => array_sum($byStatus)] + $byStatus,
            'users' => [
                'total' => (int) $users->sum(),
                'active' => (int) ($users[UserStatus::Active->value] ?? 0),
                'suspended' => (int) ($users[UserStatus::Suspended->value] ?? 0),
                'new_last_7_days' => User::query()->where('created_at', '>=', now()->subDays(7))->count(),
            ],
            'contact_messages' => [
                'new' => ContactMessage::query()->where('status', ContactMessageStatus::New)->count(),
            ],
        ];
    }
}
