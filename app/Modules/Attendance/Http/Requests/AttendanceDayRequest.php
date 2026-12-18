<?php

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Enums\AttendanceStatus;
use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class AttendanceDayRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'team' => ['sometimes', 'nullable', 'string', 'max:120'],
            'role' => ['sometimes', 'nullable', 'in:admin,mentor,student'],
            'status' => ['sometimes', 'nullable', Rule::enum(AttendanceStatus::class)],
        ];
    }
}
