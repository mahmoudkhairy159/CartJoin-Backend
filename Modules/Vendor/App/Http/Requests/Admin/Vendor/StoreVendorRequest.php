<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\Vendor;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreVendorRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * Vendor names/descriptions are translatable; the slug/email/phone/logo
     * live on the base `vendors` table.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string', 'max:5000'];
        }

        $rules['slug'] = ['nullable', 'string', 'max:255', 'unique:vendors,slug'];
        $rules['email'] = ['required', 'email', 'max:255', 'unique:vendors,email'];
        $rules['phone'] = ['nullable', 'regex:/^\+\d{10,15}$/', 'max:255', 'unique:vendors,phone'];
        $rules['website'] = ['nullable', 'string', 'max:255', 'url'];
        $rules['logo'] = ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg,webp', 'max:15000'];
        $rules['is_active'] = ['nullable', 'in:0,1'];

        return $rules;
    }
}
