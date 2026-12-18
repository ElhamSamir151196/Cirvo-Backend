<?php

namespace App\Modules\World\DTOs;

/**
 * The walkable model of one workspace, shared by the clients (drawing, click-to-move) and the world
 * server (authoritative movement). Coordinates are tiles, origin top-left.
 *
 *  - `collision`: one string per row, `#` = blocked (wall, furniture, outside), `.` = floor;
 *  - `rooms`: the rooms placed on the map with their tile rectangle (`area`);
 *  - `furniture`: blocked props, for drawing only (collision already contains them);
 *  - `spawn`: where people appear when they enter.
 */
final readonly class WorldMap
{
    public const SOURCE_GENERATED = 'generated';

    public const SOURCE_UPLOADED = 'uploaded';

    /**
     * @param  list<string>  $collision
     * @param  list<array{id: string, slug: string, name: string, type: string, color: string, is_private: bool, capacity: ?int, area: array{x: int, y: int, width: int, height: int}}>  $rooms
     * @param  list<array{kind: string, x: int, y: int, width: int, height: int}>  $furniture
     * @param  array{x: int, y: int}  $spawn
     */
    public function __construct(
        public int $width,
        public int $height,
        public int $tileSize,
        public string $source,
        public array $collision,
        public array $rooms,
        public array $furniture,
        public array $spawn,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $data = [
            'width' => $this->width,
            'height' => $this->height,
            'tile_size' => $this->tileSize,
            'source' => $this->source,
            'collision' => $this->collision,
            'rooms' => $this->rooms,
            'furniture' => $this->furniture,
            'spawn' => $this->spawn,
        ];

        return ['version' => self::versionOf($data), ...$data];
    }

    /** Changes whenever anything that matters for movement or drawing changes. */
    public function version(): string
    {
        return $this->toArray()['version'];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function versionOf(array $data): string
    {
        return substr(sha1((string) json_encode($data)), 0, 12);
    }
}
