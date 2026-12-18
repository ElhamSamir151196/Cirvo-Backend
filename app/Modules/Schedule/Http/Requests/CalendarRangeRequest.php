<?php

namespace App\Modules\Schedule\Http\Requests;

use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** A date range of the calendar: `from`–`to` (local dates, at most 62 days), optional `audience`. */
final class CalendarRangeRequest extends FormRequest
{
    use TranslatesAttributes;

    public const MAX_DAYS = 62;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', function (string $attribute, mixed $value, \Closure $fail): void {
                $from = CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->input('from'));
                if ($from && CarbonImmutable::createFromFormat('!Y-m-d', (string) $value)->diffInDays($from, true) > self::MAX_DAYS) {
                    $fail(__('api.schedules.range_too_long', ['days' => self::MAX_DAYS]));
                }
            }],
            'audience' => ['sometimes', 'in:everyone,mentors,students'],
        ];
    }

    public function from(): string
    {
        return (string) $this->input('from');
    }

    public function to(): string
    {
        return (string) $this->input('to');
    }

    public function audience(): string
    {
        return (string) $this->input('audience', 'everyone');
    }
}
