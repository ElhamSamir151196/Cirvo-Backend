<?php

namespace App\Modules\AccessLink\Models;

use App\Models\User;
use App\Modules\AccessLink\Enums\AccessLinkStatus;
use App\Modules\AccessLink\Enums\AccessLinkType;
use App\Modules\AccessLink\Enums\GuestStatus;
use App\Modules\Organization\Models\Organization;
use App\Modules\Workspace\Models\Room;
use App\Modules\Workspace\Models\Workspace;
use App\Shared\Traits\BelongsToOrganization;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A controlled access link (SRS §4.3–4.4).
 *
 * Secrets: guest and passwordless links carry a random token that is shown once and stored
 * only as a SHA-256 hash (+ an 8-char prefix to recognise it in the list). A private link's
 * code is not a secret — it only locates the workspace — so it is stored as is.
 *
 * @property string $id
 * @property string $organization_id
 * @property AccessLinkType $type
 * @property string $name
 * @property string $workspace_id
 * @property ?string $room_id
 * @property ?string $code
 * @property ?string $token_hash
 * @property ?string $token_prefix
 * @property ?string $target_user_id
 * @property ?Carbon $expires_at
 * @property ?int $max_uses
 * @property int $uses_count
 * @property bool $requires_approval
 * @property ?array<string, bool> $permissions
 * @property ?Carbon $revoked_at
 * @property ?Carbon $last_used_at
 * @property-read Organization $organization
 * @property-read Workspace $workspace
 * @property-read ?Room $room
 * @property-read ?User $targetUser
 */
#[Fillable(['type', 'name', 'workspace_id', 'room_id', 'target_user_id', 'expires_at', 'max_uses', 'requires_approval', 'permissions'])]
class AccessLink extends Model
{
    use BelongsToOrganization, HasUuids;

    public const TOKEN_LENGTH = 40;

    public const CODE_LENGTH = 12;

    public const DEFAULT_GUEST_PERMISSIONS = ['microphone' => true, 'camera' => true, 'screen_share' => false, 'chat' => true];

    /** @var array<string, mixed> */
    protected $attributes = ['uses_count' => 0, 'requires_approval' => false];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => AccessLinkType::class,
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'last_used_at' => 'datetime',
            'max_uses' => 'integer',
            'uses_count' => 'integer',
            'requires_approval' => 'boolean',
            'permissions' => 'array',
        ];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Finds a guest / passwordless link by its raw token, outside any tenant (public endpoints). */
    public static function findByToken(string $token, AccessLinkType $type): ?self
    {
        return self::query()->withoutGlobalScopes()
            ->where('type', $type)
            ->where('token_hash', self::hashToken($token))
            ->first();
    }

    public function status(): AccessLinkStatus
    {
        return match (true) {
            $this->revoked_at !== null => AccessLinkStatus::Revoked,
            $this->max_uses !== null && $this->uses_count >= $this->max_uses => AccessLinkStatus::Used,
            $this->expires_at !== null && $this->expires_at->isPast() => AccessLinkStatus::Expired,
            default => AccessLinkStatus::Active,
        };
    }

    public function isUsable(): bool
    {
        return $this->status() === AccessLinkStatus::Active;
    }

    /** Full URL for private links; for secret links only "…/g/AbCd1234…" (the token is not stored). */
    public function displayUrl(): string
    {
        $base = config('app.frontend_url').'/'.$this->type->pathPrefix().'/';

        return $this->code !== null ? $base.$this->code : $base.$this->token_prefix.'…';
    }

    /** @param Builder<AccessLink> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('revoked_at')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->where(fn (Builder $q) => $q->whereNull('max_uses')->orWhereColumn('uses_count', '<', 'max_uses'));
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @return BelongsTo<Room, $this> */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /** @return BelongsTo<User, $this> */
    public function targetUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'target_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<GuestSession, $this> */
    public function guests(): HasMany
    {
        return $this->hasMany(GuestSession::class);
    }

    /**
     * Guests waiting for a host (not yet expired).
     *
     * @return HasMany<GuestSession, $this>
     */
    public function pendingGuests(): HasMany
    {
        return $this->guests()->where('status', GuestStatus::Pending)->where('expires_at', '>', now());
    }
}
