<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Admin\FlashSale;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateFlashSaleRequest extends BaseFormRequest
{
    /**
     * Admin flash-sale update request.
     *
     * Translatable fields use the locale-keyed `{locale}.{field}` shape (the
     * same loop pattern as StoreProductRequest) so `validated()` returns the
     * nested arrays Astrotomic's Translatable fill() consumes. The previous
     * attribute-keyed `name.*` rules validated `{name: {en, ar}}` payloads but
     * the validated bag was silently dropped by the model update — a 200 no-op.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['sometimes', 'required', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['sometimes', 'nullable', 'string'];
            $rules[$locale.'.slug'] = ['sometimes', 'nullable', 'string', 'max:255'];
        }

        $rules['starts_at'] = ['sometimes', 'nullable', 'date'];
        $rules['ends_at'] = ['sometimes', 'nullable', 'date', 'after:starts_at'];
        $rules['image'] = ['sometimes', 'image', 'mimes:jpeg,png,jpg,webp', 'max:5000'];

        return $rules;
    }
}
