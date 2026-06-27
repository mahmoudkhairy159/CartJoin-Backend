<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Vendor\Vendor;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

/**
 * Vendor portal (vendor-api guard) self-service profile update.
 *
 * slug/email are intentionally NOT editable from the portal — they are
 * identity/credential concerns. The acting vendor may only update descriptive
 * fields. vendor_id is never accepted from the body (resolved from auth).
 */
class UpdateVendorRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string', 'max:5000'];
        }

        $rules['phone'] = ['nullable', 'regex:/^\+\d{10,15}$/', 'max:255'];
        $rules['website'] = ['nullable', 'string', 'max:255', 'url'];
        $rules['logo'] = ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg,webp', 'max:15000'];

        return $rules;
    }
}
