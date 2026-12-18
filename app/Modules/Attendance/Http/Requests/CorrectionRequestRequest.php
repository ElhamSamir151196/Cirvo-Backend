<?php

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Enums\AttendanceStatus;
use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** "Request edit" (mentor) and its decision (admin). */
final class CorrectionRequestRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => [$this->routeIs('*.correction-requests.store') ? 'required' : 'nullable', 'string', 'min:5', 'max:500'],
            'status' => ['sometimes', 'nullable', Rule::enum(AttendanceStatus::class)->only(AttendanceStatus::adjustable())],
        ];
    }

    public function status(): ?AttendanceStatus
    {
        return $this->filled('status') ? AttendanceStatus::from((string) $this->input('status')) : null;
    }
}
