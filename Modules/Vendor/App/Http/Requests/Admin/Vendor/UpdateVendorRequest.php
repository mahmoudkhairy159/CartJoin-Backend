<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Requests\Admin\Vendor;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateVendorRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $id = $this->route('id');
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.description'] = ['nullable', 'string', 'max:5000'];
        }

        $rules['slug'] = ['nullable', 'string', 'max:255', Rule::unique('vendors', 'slug')->ignore($id)];
        $rules['email'] = ['required', 'email', 'max:255', Rule::unique('vendors', 'email')->ignore($id)];
        $rules['phone'] = ['nullable', 'regex:/^\+\d{10,15}$/', 'max:255', Rule::unique('vendors', 'phone')->ignore($id)];
        $rules['website'] = ['nullable', 'string', 'max:255', 'url'];
        $rules['logo'] = ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg,webp', 'max:15000'];
        $rules['is_active'] = ['nullable', 'in:0,1'];

        return $rules;
    }
}
