<?php

namespace App\Modules\Organization\Http\Requests;

use App\Modules\Organization\DTOs\OrganizationSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** PATCH preferences: every field is optional; only sent fields change. */
final class UpdateOrganizationSettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:150'],
            'timezone' => ['sometimes', 'required', 'timezone:all'],
            'locale' => ['sometimes', 'required', Rule::in(config('app.supported_locales'))],
            'attendance' => ['sometimes', 'array:'.implode(',', array_keys(OrganizationSettings::DEFAULTS['attendance']))],
            'attendance.grace_period_minutes' => ['sometimes', 'integer', 'min:0', 'max:120'],
            'attendance.heartbeat_interval_seconds' => ['sometimes', 'integer', 'min:10', 'max:300'],
            'attendance.minimum_attendance_percent' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'preferences' => ['sometimes', 'array:'.implode(',', array_keys(OrganizationSettings::DEFAULTS['preferences']))],
        ];

        foreach (['track_idle_time', 'allow_breaks', 'lateness_alerts_for_mentors'] as $key) {
            $rules['attendance.'.$key] = ['sometimes', 'boolean'];
        }

        foreach (array_keys(OrganizationSettings::DEFAULTS['preferences']) as $key) {
            $rules['preferences.'.$key] = ['sometimes', 'boolean'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'timezone' => __('api.attributes.timezone'),
            'attendance.grace_period_minutes' => __('api.attributes.attendance.grace_period_minutes'),
            'attendance.heartbeat_interval_seconds' => __('api.attributes.attendance.heartbeat_interval_seconds'),
            'attendance.minimum_attendance_percent' => __('api.attributes.attendance.minimum_attendance_percent'),
        ];
    }

    /**
     * Validated changes only.
     *
     * @return array<string, mixed>
     */
    public function changes(): array
    {
        return $this->validated();
    }
}
