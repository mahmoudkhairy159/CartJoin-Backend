<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\AttributeGroup;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateAttributeGroupRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $rules = [];

        // `name` is translatable — validated per locale.
        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.name'] = ['sometimes', 'string', 'max:255'];
        }

        $rules['sort_order'] = ['nullable', 'integer', 'min:0'];

        return $rules;
    }
}
