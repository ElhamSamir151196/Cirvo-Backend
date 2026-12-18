<?php

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\DTOs\AdjustmentData;
use App\Modules\Attendance\Enums\AttendanceStatus;
use App\Modules\Attendance\Models\AttendanceRecord;
use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * "Adjust": status, first join (local "HH:MM" on the session's date, or null = never joined) and/or
 * connected minutes, always with a reason.
 */
final class AdjustAttendanceRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:500'],
            'status' => ['sometimes', Rule::enum(AttendanceStatus::class)->only(AttendanceStatus::adjustable())],
            'first_join' => ['sometimes', 'nullable', 'date_format:H:i'],
            'connected_minutes' => ['sometimes', 'integer', 'min:0', 'max:1440'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->hasAny(['status', 'first_join', 'connected_minutes'])) {
                $validator->errors()->add('status', __('api.attendance.nothing_to_change'));
            }
        }];
    }

    public function adjustment(AttendanceRecord $record): AdjustmentData
    {
        $firstJoin = false;
        if ($this->has('first_join')) {
            $time = $this->input('first_join');
            $firstJoin = $time === null ? null : CarbonImmutable::createFromFormat(
                'Y-m-d H:i',
                $record->session->local_date->toDateString().' '.$time,
                $record->session->policy['timezone'],
            )->getTimestamp();
        }

        return new AdjustmentData(
            reason: (string) $this->input('reason'),
            status: $this->has('status') ? AttendanceStatus::from((string) $this->input('status')) : null,
            firstJoinAt: $firstJoin,
            connectedSeconds: $this->has('connected_minutes') ? (int) $this->input('connected_minutes') * 60 : null,
        );
    }
}
