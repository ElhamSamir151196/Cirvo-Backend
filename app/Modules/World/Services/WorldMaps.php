<?php

namespace App\Modules\World\Services;

use App\Modules\Workspace\Models\Workspace;
use App\Modules\World\DTOs\WorldMap;

/** The world model of a workspace: from its uploaded Tiled map, or generated from its rooms. */
final class WorldMaps
{
    public function __construct(private readonly OfficeLayout $layout, private readonly TiledMapReader $tiled) {}

    public function for(Workspace $workspace): WorldMap
    {
        $rooms = $workspace->rooms()->get();

        return $workspace->mapSize() !== null
            ? $this->tiled->read($workspace->map_config ?? [], $rooms)
            : $this->layout->generate($rooms);
    }
}
