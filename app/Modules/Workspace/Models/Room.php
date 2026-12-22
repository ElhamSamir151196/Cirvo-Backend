<?php

namespace App\Modules\Workspace\Models;

use App\Models\User;
use App\Modules\Workspace\Enums\RoomColor;
use App\Modules\Workspace\Enums\RoomType;
use App\Shared\Traits\BelongsToOrganization;
use App\Shared\Traits\HasSlug;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A room of a workspace with its access rules ("Access rules" modal of the design).
 *
 * @property string $id
 * @property string $organization_id
 * @property string $workspace_id
 * @property string $name
 * @property string $slug
 * @property RoomType $type
 * @property RoomColor $color
 * @property bool $is_private
 * @property bool $allow_guests
 * @property array{microphone: bool, camera: bool, screen_share: bool, recording: bool} $features
 * @property ?int $capacity
 * @property ?array{x: int, y: int, width: int, height: int} $area
 * @property-read Workspace $workspace
 */
#[Fillable(['workspace_id', 'name', 'slug', 'type', 'color', 'is_private', 'allow_guests', 'features', 'capacity', 'area', 'sort_order'])]
class Room extends Model
{
    use BelongsToOrganization, HasSlug, HasUuids;

    public const DEFAULT_FEATURES = ['microphone' => true, 'camera' => true, 'screen_share' => true, 'recording' => false];

    /** @var array<string, mixed> */
    protected $attributes = [
        'type' => 'open',
        'color' => 'blue',
        'is_private' => false,
        'allow_guests' => false,
        'sort_order' => 0,
    ];

    protected static function booted(): void
    {
        static::creating(function (Room $room): void {
            $room->features = [...self::DEFAULT_FEATURES, ...($room->features ?? [])];
        });
    }

    protected function slugScope(): array
    {
        return ['workspace_id'];
    }

    /** Recording needs one conversation for the whole room (meeting and guest rooms), and to be allowed in its rules. */
    public function allowsRecording(): bool
    {
        return ($this->features['recording'] ?? false) && in_array($this->type, [RoomType::Meeting, RoomType::Guest], true);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => RoomType::class,
            'color' => RoomColor::class,
            'is_private' => 'boolean',
            'allow_guests' => 'boolean',
            'features' => 'array',
            'area' => 'array',
            'capacity' => 'integer',
        ];
    }

    /** @return BelongsTo<Workspace, $this> */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * People allowed into a private room.
     *
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'room_members')->withPivot('added_by', 'created_at');
    }
}
