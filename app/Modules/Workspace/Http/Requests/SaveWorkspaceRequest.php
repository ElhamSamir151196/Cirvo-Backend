<?php

namespace App\Modules\Workspace\Http\Requests;

use App\Modules\Workspace\Models\Workspace;
use App\Shared\Http\Requests\Concerns\TranslatesAttributes;
use App\Shared\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Create (POST: name required) or update (PATCH: any field) a workspace. Names are unique per organization. */
final class SaveWorkspaceRequest extends FormRequest
{
    use TranslatesAttributes;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $workspace = $this->route('workspace');

        return [
            'name' => [
                $this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'min:2', 'max:120',
                Rule::unique('workspaces', 'name')
                    ->where('organization_id', app(TenantContext::class)->id())
                    ->ignore($workspace instanceof Workspace ? $workspace->id : null),
            ],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array{name?: string, description?: ?string}
     */
    public function attributesToSave(): array
    {
        $data = $this->safe()->only(['name', 'description']);

        if (isset($data['name'])) {
            $data['name'] = trim($data['name']);
        }

        return $data;
    }
}
