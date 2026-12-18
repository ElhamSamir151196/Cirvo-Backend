<?php

namespace App\Modules\Member\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Suspend / remove / revoke sessions: an optional reason, shown in the audit log. */
final class MemberActionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:500']];
    }

    public function reason(): ?string
    {
        $reason = trim((string) $this->input('reason'));

        return $reason === '' ? null : $reason;
    }
}
