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
     * @param  list<array{id: string, slug: string, name: string, type: string, color: string, is_private: bool, recording: bool, capacity: ?int, area: array{x: int, y: int, width: int, height: int}}>  $rooms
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

    /** The same map with everything outside one room left out (guests); null when the room isn't on it. */
    public function onlyRoom(string $roomId): ?self
    {
        $room = collect($this->rooms)->firstWhere('id', $roomId);
        if ($room === null) {
            return null;
        }

        ['x' => $left, 'y' => $top, 'width' => $width, 'height' => $height] = $room['area'];
        $collision = [];
        foreach ($this->collision as $y => $row) {
            $inside = $y >= $top && $y < $top + $height;
            $collision[] = $inside
                ? str_repeat('#', $left).substr($row, $left, $width).str_repeat('#', max(0, $this->width - $left - $width))
                : str_repeat('#', $this->width);
        }

        return new self(
            $this->width, $this->height, $this->tileSize, $this->source, $collision, [$room],
            array_values(array_filter($this->furniture, fn (array $item) => $item['x'] >= $left && $item['y'] >= $top
                && $left + $width >= $item['x'] + $item['width'] && $top + $height >= $item['y'] + $item['height'])),
            ['x' => $left + intdiv($width, 2), 'y' => $top + intdiv($height, 2)],
        );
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
