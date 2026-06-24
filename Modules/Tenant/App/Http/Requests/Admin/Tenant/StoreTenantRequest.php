<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Admin\Tenant;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Tenant\App\Enums\TenantTypeEnum;

class StoreTenantRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = $this->localizedNameRules();
        }

        $rules = array_merge($rules, [
            'code' => ['nullable', 'string', 'max:255', 'unique:tenants,code'],
            'type' => ['required', 'integer', Rule::in(TenantTypeEnum::getValues())],
            'is_active' => ['required', 'in:0,1'],
            'email' => ['nullable', 'email', 'max:255', 'unique:tenants,email'],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                'unique:tenants,phone',
            ],
            'image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg', 'max:15000'],
        ]);

        return $rules;
    }

    private function localizedNameRules(): array
    {
        return ['required', 'string', 'max:255'];
    }
}
