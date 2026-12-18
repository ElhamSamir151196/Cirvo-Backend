<?php

namespace App\Modules\Schedule\Http\Requests;

use App\Modules\Schedule\Enums\AbsenceType;
use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Approved leave / absence of one member (at most a year long). */
final class SaveAbsenceRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'bail', 'uuid', Rule::exists('organization_members', 'user_id')->where('organization_id', app(TenantContext::class)->id())],
            'type' => ['required', Rule::enum(AbsenceType::class)],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:'.$this->yearAfterStart()],
            'reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    private function yearAfterStart(): string
    {
        $start = strtotime((string) $this->input('starts_on'));

        return $start === false ? '2100-01-01' : date('Y-m-d', strtotime('+1 year', $start));
    }
}
