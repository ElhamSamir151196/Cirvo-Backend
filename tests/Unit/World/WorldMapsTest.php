<?php

use App\Modules\Workspace\Models\Room;
use App\Modules\World\DTOs\WorldMap;
use App\Modules\World\Services\OfficeLayout;
use App\Modules\World\Services\TiledMapReader;

function fakeRoom(string $id, string $type, bool $private = false, ?array $area = null): Room
{
    return (new Room)->forceFill([
        'id' => $id, 'slug' => $id, 'name' => ucfirst($id), 'type' => $type, 'color' => 'blue',
        'is_private' => $private, 'capacity' => null, 'area' => $area,
    ]);
}

/** Tiles reachable from the spawn by walking (4 directions). */
function reachable(array $map): array
{
    $seen = [$map['spawn']['x'].':'.$map['spawn']['y'] => true];
    $queue = [[$map['spawn']['x'], $map['spawn']['y']]];
    while ($queue) {
        [$x, $y] = array_shift($queue);
        foreach ([[1, 0], [-1, 0], [0, 1], [0, -1]] as [$dx, $dy]) {
            [$nx, $ny] = [$x + $dx, $y + $dy];
            if (($map['collision'][$ny][$nx] ?? '#') === '.' && ! isset($seen["$nx:$ny"])) {
                $seen["$nx:$ny"] = true;
                $queue[] = [$nx, $ny];
            }
        }
    }

    return $seen;
}

it('generates an office where every room can be walked into from the spawn', function () {
    $rooms = collect(['lobby', 'open', 'meeting', 'focus', 'guest', 'open', 'meeting'])->map(fn ($type, $i) => fakeRoom("room$i", $type, $i === 3));
    $map = (new OfficeLayout)->generate($rooms)->toArray();

    expect($map['source'])->toBe(WorldMap::SOURCE_GENERATED)
        ->and($map['tile_size'])->toBe(32)
        ->and($map['rooms'])->toHaveCount(7)
        ->and($map['collision'])->toHaveCount($map['height'])
        ->and(collect($map['collision'])->every(fn ($row) => strlen($row) === $map['width']))->toBeTrue()
        ->and($map['collision'][$map['spawn']['y']][$map['spawn']['x']])->toBe('.');

    // The outer border is closed.
    expect($map['collision'][0])->toBe(str_repeat('#', $map['width']))
        ->and(end($map['collision']))->toBe(str_repeat('#', $map['width']));

    $walkable = reachable($map);
    foreach ($map['rooms'] as $room) {
        $a = $room['area'];
        $inside = collect(range($a['y'], $a['y'] + $a['height'] - 1))->flatMap(fn ($y) => collect(range($a['x'], $a['x'] + $a['width'] - 1))->map(fn ($x) => "$x:$y"));
        expect($inside->contains(fn ($key) => isset($walkable[$key])))->toBeTrue("{$room['name']} can't be reached");
    }

    // Furniture is blocked and inside the map.
    foreach ($map['furniture'] as $item) {
        expect($map['collision'][$item['y']][$item['x']])->toBe('#');
    }

    // Same rooms → same office (everyone sees the same map), and the version follows changes.
    expect((new OfficeLayout)->generate($rooms)->version())->toBe($map['version'])
        ->and((new OfficeLayout)->generate($rooms->take(3))->version())->not->toBe($map['version']);
});

it('adds bands below for many rooms and still works without rooms', function () {
    $many = (new OfficeLayout)->generate(collect(range(1, 15))->map(fn ($i) => fakeRoom("r$i", 'meeting')))->toArray();
    expect($many['rooms'])->toHaveCount(15)
        ->and($many['height'])->toBeGreaterThan(40)
        ->and(count(reachable($many)))->toBeGreaterThan(15 * 30);

    $empty = (new OfficeLayout)->generate(collect())->toArray();
    expect($empty['rooms'])->toBe([])
        ->and($empty['width'])->toBe(OfficeLayout::MIN_WIDTH)
        ->and($empty['collision'][$empty['spawn']['y']][$empty['spawn']['x']])->toBe('.');
});

it('reads collision, spawn and rooms from a Tiled map', function () {
    $data = array_fill(0, 10 * 8, 0);
    foreach (range(0, 9) as $x) {
        $data[$x] = 5;
    }
    $data[3 * 10 + 4] = 9;

    $map = [
        'orientation' => 'orthogonal', 'width' => 10, 'height' => 8, 'tilewidth' => 32, 'tileheight' => 32,
        'layers' => [
            ['name' => 'floor', 'type' => 'tilelayer', 'data' => array_fill(0, 80, 1)],
            ['name' => 'Group', 'type' => 'group', 'layers' => [['name' => 'Collision', 'type' => 'tilelayer', 'data' => $data]]],
            ['name' => 'markers', 'type' => 'objectgroup', 'objects' => [['name' => 'Spawn', 'x' => 4 * 32 + 5, 'y' => 3 * 32 + 5]]],
        ],
    ];
    $rooms = collect([fakeRoom('studio', 'open', area: ['x' => 0, 'y' => 4, 'width' => 5, 'height' => 4]), fakeRoom('nowhere', 'open'), fakeRoom('outside', 'open', area: ['x' => 8, 'y' => 6, 'width' => 5, 'height' => 5])]);

    $world = (new TiledMapReader)->read($map, $rooms)->toArray();

    expect($world['source'])->toBe(WorldMap::SOURCE_UPLOADED)
        ->and($world['collision'][0])->toBe('##########')
        ->and($world['collision'][3][4])->toBe('#')
        ->and($world['collision'][1])->toBe('..........')
        // The spawn object sits on a blocked tile: the nearest free tile is used.
        ->and($world['collision'][$world['spawn']['y']][$world['spawn']['x']])->toBe('.')
        ->and(abs($world['spawn']['x'] - 4) + abs($world['spawn']['y'] - 3))->toBe(1)
        ->and(collect($world['rooms'])->pluck('id')->all())->toBe(['studio']);
});
