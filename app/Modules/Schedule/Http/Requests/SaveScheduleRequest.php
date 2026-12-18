<?php

namespace App\Modules\Schedule\Http\Requests;

use App\Modules\Organization\DTOs\OrganizationSettings;
use App\Modules\Organization\Models\Organization;
use App\Modules\Schedule\DTOs\ScheduleData;
use App\Modules\Schedule\Enums\ScheduleColor;
use App\Modules\Schedule\Enums\ScheduleKind;
use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use App\Shared\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The "New schedule" modal (create and edit send the full form).
 * Days are Carbon weekday numbers (0 = Sunday … 6 = Saturday). Times are local "HH:MM" in `timezone`;
 * a session ends on the same day it starts. Grace period and minimum attendance default to the
 * organization's attendance settings.
 */
final class SaveScheduleRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $organizationId = app(TenantContext::class)->id();

        return [
            'title' => ['required', 'string', 'max:120'],
            'color' => ['sometimes', Rule::enum(ScheduleColor::class)],
            'kind' => ['sometimes', Rule::enum(ScheduleKind::class)],
            'room_id' => ['nullable', 'bail', 'uuid', Rule::exists('rooms', 'id')->where('organization_id', $organizationId)],
            'timezone' => ['sometimes', 'timezone:all'],
            'days' => [Rule::requiredIf(fn () => $this->kind() === ScheduleKind::Recurring), 'array', 'min:1', 'max:7'],
            'days.*' => ['integer', 'between:0,6', 'distinct'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'starts_on' => [Rule::requiredIf(fn () => $this->kind() === ScheduleKind::OneOff), 'date_format:Y-m-d'],
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'grace_minutes' => ['sometimes', 'integer', 'between:0,120'],
            'minimum_attendance_percent' => ['sometimes', 'integer', 'between:0,100'],
            'break_minutes' => ['sometimes', 'integer', 'between:0,240'],
            'user_ids' => ['array', 'max:500'],
            'user_ids.*' => ['bail', 'uuid', 'distinct', Rule::exists('organization_members', 'user_id')->where('organization_id', $organizationId)],
            'team_ids' => ['array', 'max:50'],
            'team_ids.*' => ['bail', 'uuid', 'distinct', Rule::exists('teams', 'id')->where('organization_id', $organizationId)],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->input('user_ids', []) === [] && $this->input('team_ids', []) === []) {
                $validator->errors()->add('user_ids', __('api.schedules.participants_required'));
            }

            [$start, $end] = [$this->minutes('start_time'), $this->minutes('end_time')];
            if ((int) $this->input('break_minutes', 0) >= $end - $start) {
                $validator->errors()->add('break_minutes', __('api.schedules.break_too_long'));
            }
        }];
    }

    public function scheduleData(): ScheduleData
    {
        $settings = OrganizationSettings::fromOrganization(Organization::query()->findOrFail(app(TenantContext::class)->id()));
        $timezone = (string) $this->input('timezone', $settings->timezone);
        $days = $this->input('days');

        return new ScheduleData(
            title: (string) $this->input('title'),
            color: ScheduleColor::from((string) $this->input('color', ScheduleColor::Purple->value)),
            kind: $this->kind(),
            roomId: $this->input('room_id'),
            timezone: $timezone,
            days: is_array($days) ? array_values(array_unique(array_map('intval', $days))) : null,
            startTime: (string) $this->input('start_time'),
            endTime: (string) $this->input('end_time'),
            startsOn: (string) $this->input('starts_on', CarbonImmutable::now($timezone)->toDateString()),
            endsOn: $this->input('ends_on'),
            graceMinutes: (int) $this->input('grace_minutes', $settings->attendance['grace_period_minutes']),
            minimumAttendancePercent: (int) $this->input('minimum_attendance_percent', $settings->attendance['minimum_attendance_percent']),
            breakMinutes: (int) $this->input('break_minutes', 0),
            userIds: array_values((array) $this->input('user_ids', [])),
            teamIds: array_values((array) $this->input('team_ids', [])),
        );
    }

    private function kind(): ScheduleKind
    {
        return ScheduleKind::tryFrom((string) $this->input('kind')) ?? ScheduleKind::Recurring;
    }

    private function minutes(string $field): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', (string) $this->input($field)));

        return $hours * 60 + $minutes;
    }
}
