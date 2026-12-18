<?php

namespace App\Modules\Schedule\Http\Requests;

use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** A public holiday: one local date per organization. */
final class SaveHolidayRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', Rule::unique('holidays', 'date')->where('organization_id', app(TenantContext::class)->id())],
            'name' => ['required', 'string', 'max:120'],
        ];
    }
}
