<?php

namespace App\Modules\Workspace\Http\Requests;

use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Upload the office map exported from the Tiled editor (JSON, orthogonal, tile layers + object layers).
 * Only the structure the clients and the world server rely on is validated; the rest is kept as is.
 */
final class UpdateWorkspaceMapRequest extends FormRequest
{
    use TranslatesAttributes;

    public const MAX_TILES = 200;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'map' => ['required', 'array'],
            'map.orientation' => ['required', 'in:orthogonal'],
            'map.width' => ['required', 'integer', 'min:5', 'max:'.self::MAX_TILES],
            'map.height' => ['required', 'integer', 'min:5', 'max:'.self::MAX_TILES],
            'map.tilewidth' => ['required', 'integer', 'in:16,32,48,64'],
            'map.tileheight' => ['required', 'integer', 'same:map.tilewidth'],
            'map.layers' => ['required', 'array', 'min:1', 'max:30'],
            'map.layers.*.name' => ['required', 'string', 'max:60'],
            'map.layers.*.type' => ['required', 'in:tilelayer,objectgroup,imagelayer,group'],
            // Tile data as a plain array (Tiled: "Tile Layer Format" = CSV). The `collision` layer is read from it.
            'map.layers.*.data' => ['sometimes', 'array'],
            'map.tilesets' => ['sometimes', 'array', 'max:20'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function map(): array
    {
        /** @var array<string, mixed> */
        return $this->input('map');
    }
}
