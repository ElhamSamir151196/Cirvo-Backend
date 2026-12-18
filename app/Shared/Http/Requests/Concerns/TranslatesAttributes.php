<?php

namespace App\Shared\Http\Requests\Concerns;

use Illuminate\Support\Facades\Lang;

/**
 * Validation messages name fields with `api.attributes.{field}` when that translation exists
 * ("The room field is required." / "حقل الغرفة مطلوب.") instead of the raw key ("room id").
 */
trait TranslatesAttributes
{
    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        $names = [];

        foreach (array_keys($this->rules()) as $field) {
            $key = 'api.attributes.'.explode('.', $field)[0];

            if (Lang::has($key)) {
                $names[$field] = __($key);
            }
        }

        return $names;
    }
}
