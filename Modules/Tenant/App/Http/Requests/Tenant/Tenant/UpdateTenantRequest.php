<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Tenant\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdateTenantRequest extends BaseFormRequest
{
    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $tenantId = app(TenantContextInterface::class)->id();
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        // Translation fields validation
        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = [
                'required',
                'string',
                'max:255',
                Rule::unique('tenant_translations', 'name')
                    ->where('locale', $locale)
                    ->ignore($tenantId, 'tenant_id'),
            ];
        }

        // Model fields validation based on actual Tenant model
        $rules = array_merge($rules, [
            'email' => ['nullable', 'email', 'max:255', Rule::unique('tenants', 'email')->ignore($tenantId)],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
                Rule::unique('tenants', 'phone')->ignore($tenantId),
            ],
            'image' => ['sometimes', 'image', 'mimes:jpeg,png,jpg,svg,webp', 'max:5048'], // 5MB
        ]);

        return $rules;
    }
}
