<?php

namespace App\Modules\World\Services;

use App\Modules\Workspace\Models\Room;
use App\Modules\World\DTOs\WorldMap;
use Illuminate\Support\Collection;

/**
 * Turns a map uploaded from the Tiled editor into the shared world model:
 *  - a tile layer named `collision` (or `walls`) blocks every tile that has a tile on it;
 *  - an object named or typed `spawn` is where people appear (otherwise the free tile nearest the center);
 *  - rooms are the workspace's rooms that have an `area` inside the map.
 */
final class TiledMapReader
{
    private const COLLISION_LAYERS = ['collision', 'walls', 'blocked'];

    /**
     * @param  array<string, mixed>  $map
     * @param  Collection<int, Room>  $rooms
     */
    public function read(array $map, Collection $rooms): WorldMap
    {
        $width = (int) $map['width'];
        $height = (int) $map['height'];
        $tile = (int) ($map['tilewidth'] ?? OfficeLayout::TILE_SIZE);
        $grid = new Grid($width, $height, false);

        foreach ($this->layers($map['layers'] ?? []) as $layer) {
            $name = strtolower((string) ($layer['name'] ?? ''));
            if (($layer['type'] ?? null) === 'tilelayer' && in_array($name, self::COLLISION_LAYERS, true) && is_array($layer['data'] ?? null)) {
                foreach (array_values($layer['data']) as $index => $gid) {
                    if ((int) $gid !== 0) {
                        $grid->set($index % $width, intdiv($index, $width), true);
                    }
                }
            }
        }

        $placed = $rooms
            ->filter(fn (Room $room) => is_array($room->area) && $width >= $room->area['x'] + $room->area['width'] && $height >= $room->area['y'] + $room->area['height'])
            ->map(fn (Room $room) => [
                'id' => $room->id,
                'slug' => $room->slug,
                'name' => $room->name,
                'type' => $room->type->value,
                'color' => $room->color->value,
                'is_private' => $room->is_private,
                'recording' => $room->allowsRecording(),
                'capacity' => $room->capacity,
                'area' => array_map('intval', $room->area),
            ])
            ->values()
            ->all();

        $inPrivate = function (int $x, int $y) use ($placed): bool {
            foreach ($placed as $room) {
                $a = $room['area'];
                if ($room['is_private'] && $x >= $a['x'] && $y >= $a['y'] && $x < $a['x'] + $a['width'] && $y < $a['y'] + $a['height']) {
                    return true;
                }
            }

            return false;
        };

        $spawn = $this->spawnObject($map['layers'] ?? [], $tile);
        $spawn = $grid->nearestFree($spawn['x'] ?? intdiv($width, 2), $spawn['y'] ?? intdiv($height, 2), $inPrivate) ?? ['x' => 0, 'y' => 0];

        return new WorldMap($width, $height, $tile, WorldMap::SOURCE_UPLOADED, $grid->rows(), $placed, [], $spawn);
    }

    /**
     * Layers in drawing order, with group layers flattened.
     *
     * @param  array<int, mixed>  $layers
     * @return list<array<string, mixed>>
     */
    private function layers(array $layers): array
    {
        $flat = [];
        foreach ($layers as $layer) {
            if (! is_array($layer)) {
                continue;
            }
            $flat[] = $layer;
            if (($layer['type'] ?? null) === 'group') {
                array_push($flat, ...$this->layers($layer['layers'] ?? []));
            }
        }

        return $flat;
    }

    /**
     * @param  array<int, mixed>  $layers
     * @return array{x: int, y: int}|null
     */
    private function spawnObject(array $layers, int $tile): ?array
    {
        foreach ($this->layers($layers) as $layer) {
            foreach (($layer['type'] ?? null) === 'objectgroup' ? ($layer['objects'] ?? []) : [] as $object) {
                $kind = strtolower((string) ($object['name'] ?? '').'|'.($object['type'] ?? $object['class'] ?? ''));
                if (str_contains($kind, 'spawn')) {
                    return ['x' => intdiv((int) ($object['x'] ?? 0), max(1, $tile)), 'y' => intdiv((int) ($object['y'] ?? 0), max(1, $tile))];
                }
            }
        }

        return null;
    }
}
