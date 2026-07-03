<?php

declare(strict_types=1);

namespace Modules\Brand\App\Http\Requests\Admin\Brand;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreBrandRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string'];
        }

        $rules['tenant_id'] = ['required', 'exists:tenants,id'];
        $rules['website_url'] = ['nullable', 'url', 'max:255'];
        $rules['image'] = ['nullable', 'image'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:0'];
        $rules['is_active'] = ['required', 'in:0,1'];

        return $rules;
    }
}
