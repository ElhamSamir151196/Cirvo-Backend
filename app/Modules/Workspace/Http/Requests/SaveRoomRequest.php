<?php

namespace App\Modules\Workspace\Http\Requests;

use App\Modules\Workspace\Enums\RoomColor;
use App\Modules\Workspace\Enums\RoomType;
use App\Modules\Workspace\Models\Room;
use App\Modules\Workspace\Models\Workspace;
use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Create (POST) or edit (PATCH) a room. The "New room" modal sends a name and privacy;
 * the map area is drawn later. Names are unique inside the workspace.
 */
final class SaveRoomRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Workspace $workspace */
        $workspace = $this->route('workspace');
        $room = $this->route('room');
        $creating = $this->isMethod('POST');

        return [
            'name' => [
                $creating ? 'required' : 'sometimes', 'string', 'min:2', 'max:100',
                Rule::unique('rooms', 'name')
                    ->where('workspace_id', $workspace->id)
                    ->ignore($room instanceof Room ? $room->id : null),
            ],
            'type' => ['sometimes', Rule::enum(RoomType::class)],
            'color' => ['sometimes', Rule::enum(RoomColor::class)],
            'capacity' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:500'],
            'area' => ['sometimes', 'nullable', 'array:x,y,width,height'],
            'area.x' => ['required_with:area', 'integer', 'min:0'],
            'area.y' => ['required_with:area', 'integer', 'min:0'],
            'area.width' => ['required_with:area', 'integer', 'min:1'],
            'area.height' => ['required_with:area', 'integer', 'min:1'],
            // Access rules can be set on create; afterwards they change through PUT .../rules.
            'is_private' => [$creating ? 'sometimes' : 'prohibited', 'boolean'],
            'allow_guests' => [$creating ? 'sometimes' : 'prohibited', 'boolean'],
        ];
    }

    /**
     * The area must fit inside the uploaded map.
     *
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var Workspace $workspace */
            $workspace = $this->route('workspace');
            $size = $workspace->mapSize();
            $area = $this->input('area');

            if ($size === null || ! is_array($area) || $validator->errors()->isNotEmpty()) {
                return;
            }

            if ($size['width'] < $area['x'] + $area['width'] || $size['height'] < $area['y'] + $area['height']) {
                $validator->errors()->add('area', __('api.rooms.area_outside_map'));
            }
        }];
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesToSave(): array
    {
        $data = $this->safe()->only(['name', 'type', 'color', 'capacity', 'area', 'is_private', 'allow_guests']);

        if (isset($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        return $data;
    }
}
