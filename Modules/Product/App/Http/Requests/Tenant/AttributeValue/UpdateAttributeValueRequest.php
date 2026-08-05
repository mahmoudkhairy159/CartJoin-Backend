<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\AttributeValue;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateAttributeValueRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        // `label` and `value` are translatable — validated per locale.
        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.label'] = ['sometimes', 'string', 'max:255'];
            $rules[$locale.'.value'] = ['sometimes', 'string', 'max:255'];
        }

        $rules['color_hex'] = ['nullable', 'string', 'max:7'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1'];

        return $rules;
    }
}
