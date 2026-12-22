<?php

namespace App\Modules\World\Services;

use App\Modules\Workspace\Enums\RoomType;
use App\Modules\Workspace\Models\Room;
use App\Modules\World\DTOs\WorldMap;
use Illuminate\Support\Collection;

/**
 * Builds an office automatically from a workspace's rooms, so every workspace can be visited before
 * anyone designs a map in Tiled. The office is made of "bands": a row of rooms, a hallway and a second
 * row of rooms, each room opening onto the hallway through a two-tile door. More rooms add bands below.
 *
 *   ##########################
 *   #  Room A  #   Room B    #
 *   #####..#########..########
 *   #        hallway         #
 *   #####..#########..########
 *   #  Room C  #   Room D    #
 *   ##########################
 *
 * The result only depends on the rooms (type, order), so everyone gets the same office.
 */
final class OfficeLayout
{
    public const TILE_SIZE = 32;

    /** Interior rows of a room. */
    public const ROOM_HEIGHT = 7;

    public const HALL_HEIGHT = 7;

    /** Rooms per row, two rows per band. */
    public const PER_ROW = 6;

    public const MAX_BANDS = 8;

    public const MIN_WIDTH = 24;

    /** Interior width by room type. */
    private const WIDTHS = ['lobby' => 12, 'open' => 12, 'meeting' => 9, 'focus' => 7, 'guest' => 9];

    /**
     * @param  Collection<int, Room>  $rooms  in display order
     */
    public function generate(Collection $rooms): WorldMap
    {
        $bands = $rooms->values()->take(self::PER_ROW * 2 * self::MAX_BANDS)->chunk(self::PER_ROW * 2)->map(fn (Collection $chunk) => $this->split($chunk->values()))->values();
        if ($bands->isEmpty()) {
            $bands = collect([[collect(), collect()]]);
        }

        $width = max(self::MIN_WIDTH, ...$bands->flatMap(fn (array $band) => [$this->rowWidth($band[0]), $this->rowWidth($band[1])])->all());
        $bandStep = 2 * self::ROOM_HEIGHT + self::HALL_HEIGHT + 3;
        $lastHasBottom = $bands->last()[1]->isNotEmpty();
        $height = ($bands->count() - 1) * $bandStep + ($lastHasBottom ? $bandStep + 1 : self::ROOM_HEIGHT + self::HALL_HEIGHT + 3);

        $grid = new Grid($width, $height);
        $placed = [];
        $furniture = [];
        $spawn = null;

        foreach ($bands as $index => [$top, $bottom]) {
            $oy = $index * $bandStep;
            $hallTop = $oy + self::ROOM_HEIGHT + 2;
            $grid->fill(1, $hallTop, $width - 2, self::HALL_HEIGHT, false);

            $this->placeRow($grid, $top, $oy + 1, $oy + self::ROOM_HEIGHT + 1, true, $placed, $furniture);
            $this->placeRow($grid, $bottom, $hallTop + self::HALL_HEIGHT + 1, $hallTop + self::HALL_HEIGHT, false, $placed, $furniture);

            // Plants at the hallway's ends.
            foreach ([[1, $hallTop], [$width - 2, $hallTop], [1, $hallTop + self::HALL_HEIGHT - 1], [$width - 2, $hallTop + self::HALL_HEIGHT - 1]] as [$x, $y]) {
                $this->prop($grid, $furniture, 'plant', $x, $y, 1, 1);
            }

            if ($index === 0) {
                // The company logo in the middle of the first hallway; people arrive just below it.
                $center = intdiv($width, 2);
                $this->prop($grid, $furniture, 'logo', $center - 1, $hallTop + 2, 2, 2);
                $spawn = ['x' => $center, 'y' => $hallTop + self::HALL_HEIGHT - 2];
            }
        }

        // Rooms are listed in display order, whatever row they were placed in.
        $order = $rooms->pluck('id')->flip();
        usort($placed, fn (array $a, array $b) => $order[$a['id']] <=> $order[$b['id']]);

        return new WorldMap($width, $height, self::TILE_SIZE, WorldMap::SOURCE_GENERATED, $grid->rows(), $placed, $furniture, $spawn ?? ['x' => 1, 'y' => 1]);
    }

    /**
     * Balances a band's rooms over its two rows by width (in order, each to the shorter row).
     *
     * @param  Collection<int, Room>  $rooms
     * @return array{0: Collection<int, Room>, 1: Collection<int, Room>}
     */
    private function split(Collection $rooms): array
    {
        $rows = [collect(), collect()];
        foreach ($rooms as $room) {
            $target = $rows[1]->count() < self::PER_ROW && ($rows[0]->count() >= self::PER_ROW || $this->rowWidth($rows[1]) < $this->rowWidth($rows[0])) ? 1 : 0;
            $rows[$target]->push($room);
        }

        return $rows;
    }

    /** @param  Collection<int, Room>  $row */
    private function rowWidth(Collection $row): int
    {
        return 1 + $row->sum(fn (Room $room) => $this->widthOf($room) + 1);
    }

    private function widthOf(Room $room): int
    {
        return self::WIDTHS[$room->type->value] ?? 9;
    }

    /**
     * Carves one row of rooms: interiors, a door in the wall facing the hallway, and furniture.
     *
     * @param  Collection<int, Room>  $row
     * @param  list<array<string, mixed>>  $placed
     * @param  list<array<string, mixed>>  $furniture
     */
    private function placeRow(Grid $grid, Collection $row, int $interiorTop, int $doorY, bool $doorBelow, array &$placed, array &$furniture): void
    {
        $x = 0;
        foreach ($row as $room) {
            $width = $this->widthOf($room);
            $grid->fill($x + 1, $interiorTop, $width, self::ROOM_HEIGHT, false);
            $door = $x + 1 + intdiv($width, 2) - 1;
            $grid->fill($door, $doorY, 2, 1, false);

            $area = ['x' => $x + 1, 'y' => $interiorTop, 'width' => $width, 'height' => self::ROOM_HEIGHT];
            $placed[] = [
                'id' => $room->id,
                'slug' => $room->slug,
                'name' => $room->name,
                'type' => $room->type->value,
                'color' => $room->color->value,
                'is_private' => $room->is_private,
                'recording' => $room->allowsRecording(),
                'capacity' => $room->capacity,
                'area' => $area,
            ];

            foreach ($this->furnitureFor($room->type, $width) as [$kind, $rx, $ry, $w, $h]) {
                // $ry counts from the wall opposite the door, so rooms below the hallway are mirrored.
                $y = $doorBelow ? $interiorTop + $ry : $interiorTop + self::ROOM_HEIGHT - $ry - $h;
                $this->prop($grid, $furniture, $kind, $area['x'] + $rx, $y, $w, $h);
            }

            $x += $width + 1;
        }
    }

    /**
     * Furniture inside a room: [kind, x, y from the far wall, width, height]. Rows next to the door stay free.
     *
     * @return list<array{0: string, 1: int, 2: int, 3: int, 4: int}>
     */
    private function furnitureFor(RoomType $type, int $width): array
    {
        return match ($type) {
            RoomType::Meeting => [['table', 2, 2, $width - 4, 2]],
            RoomType::Open => [
                ...array_merge(...array_map(fn (int $ry) => array_map(fn (int $rx) => ['desk', $rx, $ry, 2, 1], range(1, $width - 3, 3)), [1, 3])),
            ],
            RoomType::Focus => [['desk', 1, 1, 2, 1], ['desk', $width - 3, 1, 2, 1], ['plant', $width - 1, 0, 1, 1]],
            RoomType::Lobby => [['sofa', 1, 1, 3, 1], ['sofa', $width - 4, 1, 3, 1], ['table', intdiv($width, 2) - 1, 3, 2, 1], ['plant', 0, self::ROOM_HEIGHT - 1, 1, 1], ['plant', $width - 1, self::ROOM_HEIGHT - 1, 1, 1]],
            RoomType::Guest => [['sofa', 1, 1, 3, 1], ['table', $width - 4, 1, 2, 1], ['plant', $width - 1, 0, 1, 1]],
        };
    }

    /** @param  list<array<string, mixed>>  $furniture */
    private function prop(Grid $grid, array &$furniture, string $kind, int $x, int $y, int $width, int $height): void
    {
        $grid->fill($x, $y, $width, $height, true);
        $furniture[] = ['kind' => $kind, 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height];
    }
}
