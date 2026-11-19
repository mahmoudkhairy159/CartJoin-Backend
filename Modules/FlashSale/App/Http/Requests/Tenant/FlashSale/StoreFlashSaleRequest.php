<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Tenant\FlashSale;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreFlashSaleRequest extends BaseFormRequest
{
    /**
     * Translations are locale-first (`en.name`), as everywhere else on this
     * surface and as the astrotomic model expects on mass assignment. The
     * rules used to be attribute-first (`name.en`), which no valid request
     * could satisfy: a payload that passed validation then reached
     * Model::create() in a shape it could not store and died on "Array to
     * string conversion", so the endpoint never created anything.
     */
    public function rules(): array
    {
        $rules = [];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
            $rules[$locale.'.slug'] = ['nullable', 'string', 'max:255'];
        }

        $rules['starts_at'] = ['nullable', 'date'];
        $rules['ends_at'] = ['nullable', 'date', 'after:starts_at'];
        $rules['publish'] = ['sometimes', 'boolean'];
        $rules['allows_stacking'] = ['sometimes', 'boolean'];
        $rules['accepts_vendor_proposals'] = ['sometimes', 'boolean'];
        $rules['image'] = ['sometimes', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5000'];

        return $rules;
    }
}
