<?php

namespace App\Modules\Organization\DTOs;

use App\Modules\Organization\Models\Organization;
use App\Shared\DTOs\DataTransferObject;

/**
 * Organization preferences ("Preferences" screen). Stored in organizations.settings (jsonb) as
 * {"attendance": {...}, "preferences": {...}}; name / timezone / locale are real columns.
 *
 * DEFAULTS is the single source of default values: a new organization has no stored settings and
 * reads these; later phases (attendance, recordings, reports) read the same object.
 */
final readonly class OrganizationSettings extends DataTransferObject
{
    public const DEFAULTS = [
        'attendance' => [
            // Minutes after a session starts before a check-in counts as late.
            'grace_period_minutes' => 10,
            // How often clients send a presence heartbeat.
            'heartbeat_interval_seconds' => 30,
            // Share of the session a student must attend to count as present.
            'minimum_attendance_percent' => 80,
            'track_idle_time' => true,
            'allow_breaks' => true,
            'lateness_alerts_for_mentors' => false,
        ],
        'preferences' => [
            'recording_consent_notice' => true,
            'daily_email_summary' => true,
            'two_factor_required' => false,
        ],
    ];

    /**
     * @param  array<string, int|bool>  $attendance
     * @param  array<string, bool>  $preferences
     */
    public function __construct(
        public string $name,
        public string $timezone,
        public string $locale,
        public array $attendance,
        public array $preferences,
    ) {}

    public static function fromOrganization(Organization $organization): self
    {
        $stored = $organization->settings ?? [];

        return new self(
            name: $organization->name,
            timezone: $organization->timezone,
            locale: $organization->locale,
            attendance: self::merge('attendance', $stored),
            preferences: self::merge('preferences', $stored),
        );
    }

    /**
     * Known keys only, stored values over defaults, cast to the default's type.
     *
     * @param  array<string, mixed>  $stored
     * @return array<string, int|bool>
     */
    private static function merge(string $group, array $stored): array
    {
        $values = [];

        foreach (self::DEFAULTS[$group] as $key => $default) {
            $value = $stored[$group][$key] ?? $default;
            $values[$key] = is_bool($default) ? (bool) $value : (int) $value;
        }

        return $values;
    }

    /**
     * Flat "group.key" => value map, used to diff changes for the audit log.
     *
     * @return array<string, mixed>
     */
    public function flatten(): array
    {
        $flat = ['name' => $this->name, 'timezone' => $this->timezone, 'locale' => $this->locale];

        foreach (['attendance', 'preferences'] as $group) {
            foreach ($this->{$group} as $key => $value) {
                $flat[$group.'.'.$key] = $value;
            }
        }

        return $flat;
    }
}
