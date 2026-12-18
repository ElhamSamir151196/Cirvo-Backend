<?php

namespace App\Modules\AccessLink\Http\Requests;

use App\Modules\AccessLink\DTOs\CreateAccessLinkData;
use App\Modules\AccessLink\Enums\AccessLinkType;
use App\Modules\Organization\Enums\MemberStatus;
use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * "Create link". Rules per type (SRS §4.4):
 *  - private: a workspace (and optionally a room); optional expiry; no cap.
 *  - guest: a room that allows guests, an expiry (max 90 days), a participant cap,
 *    optional host approval and the features guests may use.
 *  - passwordless: one active member, expires in 5–1440 minutes, single use; optionally sent by SMS.
 */
final class CreateAccessLinkRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $organizationId = app(TenantContext::class)->id();
        $type = $this->enum('type', AccessLinkType::class);

        return [
            'type' => ['required', Rule::enum(AccessLinkType::class)],
            'name' => ['nullable', 'string', 'max:120'],
            'workspace_id' => ['bail', 'required', 'uuid', Rule::exists('workspaces', 'id')->where('organization_id', $organizationId)],
            'room_id' => [
                'bail', $type === AccessLinkType::Guest ? 'required' : 'nullable', 'uuid',
                Rule::exists('rooms', 'id')
                    ->where('organization_id', $organizationId)
                    ->where('workspace_id', (string) $this->input('workspace_id'))
                    ->when($type === AccessLinkType::Guest, fn ($rule) => $rule->where('allow_guests', true)),
            ],
            'expires_at' => [
                $type === AccessLinkType::Guest ? 'required' : 'nullable',
                'date', 'after:now', 'before:'.now()->addDays(90)->toIso8601String(),
            ],
            'expires_in_minutes' => [
                Rule::requiredIf($type === AccessLinkType::Passwordless), 'nullable', 'integer', 'min:5', 'max:1440',
            ],
            'max_uses' => [Rule::requiredIf($type === AccessLinkType::Guest), 'nullable', 'integer', 'min:1', 'max:500'],
            'requires_approval' => ['sometimes', 'boolean'],
            'permissions' => ['sometimes', 'array:microphone,camera,screen_share,chat'],
            'permissions.*' => ['boolean'],
            'user_id' => [
                'bail', Rule::requiredIf($type === AccessLinkType::Passwordless), 'nullable', 'uuid',
                Rule::exists('organization_members', 'user_id')
                    ->where('organization_id', $organizationId)
                    ->where('status', MemberStatus::Active->value),
            ],
            'send_sms' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['room_id.exists' => __('api.links.room_not_allowed')];
    }

    public function toDto(): CreateAccessLinkData
    {
        /** @var AccessLinkType $type */
        $type = $this->enum('type', AccessLinkType::class);
        $isGuest = $type === AccessLinkType::Guest;
        $isPasswordless = $type === AccessLinkType::Passwordless;

        $expiresAt = $isPasswordless
            ? now()->addMinutes($this->integer('expires_in_minutes'))
            : ($this->filled('expires_at') ? Carbon::parse($this->string('expires_at')->toString()) : null);

        return new CreateAccessLinkData(
            type: $type,
            name: $this->filled('name') ? trim($this->string('name')->toString()) : null,
            workspaceId: $this->string('workspace_id')->toString(),
            roomId: $this->filled('room_id') ? $this->string('room_id')->toString() : null,
            expiresAt: $expiresAt,
            maxUses: $isPasswordless ? 1 : ($isGuest ? $this->integer('max_uses') : null),
            requiresApproval: $isGuest && $this->boolean('requires_approval'),
            permissions: $isGuest ? array_map(fn ($value) => (bool) $value, (array) $this->input('permissions', [])) : null,
            targetUserId: $isPasswordless ? $this->string('user_id')->toString() : null,
            sendSms: $isPasswordless && $this->boolean('send_sms'),
        );
    }
}
