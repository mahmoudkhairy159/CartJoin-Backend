<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Tenant\FlashSale;

use Illuminate\Support\Str;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateFlashSaleRequest extends BaseFormRequest
{
    /**
     * Translations are locale-first (`en.name`), as everywhere else on this
     * surface and as the astrotomic model expects on mass assignment. The
     * rules used to be attribute-first (`name.en`), which no valid request
     * could satisfy: a payload that passed validation then reached
     * Model::create() in a shape it could not store and died on "Array to
     * string conversion", so the endpoint never created anything.
     */

    /**
     * `flash_sale_translations.slug` is NOT NULL, so a payload that only
     * carries a name has to derive one — the same convention CMS pages use.
     */
    protected function prepareForValidation(): void
    {
        $payload = [];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $translation = $this->input($locale);

            if (! is_array($translation)) {
                continue;
            }

            if (empty($translation['slug']) && ! empty($translation['name'])) {
                $translation['slug'] = Str::slug((string) $translation['name']);
                $payload[$locale] = $translation;
            }
        }

        if ($payload !== []) {
            $this->merge($payload);
        }
    }

    public function rules(): array
    {
        $rules = [];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.name'] = ['sometimes', 'required', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
            $rules[$locale.'.slug'] = ['nullable', 'string', 'max:255'];
        }

        $rules['starts_at'] = ['sometimes', 'nullable', 'date'];
        $rules['ends_at'] = ['sometimes', 'nullable', 'date', 'after:starts_at'];
        $rules['image'] = ['sometimes', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5000'];

        return $rules;
    }
}
