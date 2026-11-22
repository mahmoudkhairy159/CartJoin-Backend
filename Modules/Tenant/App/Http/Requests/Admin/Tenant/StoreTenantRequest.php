<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Requests\Admin\Tenant;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Tenant\App\Enums\CommerceMode;
use Modules\Tenant\App\Enums\TenantTypeEnum;

class StoreTenantRequest extends BaseFormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['idempotency_key' => $this->header('Idempotency-Key')]);
        if (is_string($this->input('code'))) {
            $this->merge(['code' => strtolower($this->input('code'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];
        $withOnboarding = $this->filled('owner') || $this->filled('plan_id');

        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = $this->localizedNameRules();
        }

        $rules = array_merge($rules, [
            'code' => ['nullable', 'string', 'max:63', 'regex:/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/',
                Rule::notIn(['api', 'www', 'app-cart-join', ...array_keys((array) config('tenancy.storefront_subdomain_aliases'))])],
            'idempotency_key' => ['nullable', Rule::requiredIf($withOnboarding), 'uuid'],
            'type' => ['required', 'integer', Rule::in(TenantTypeEnum::getValues())],
            'is_active' => ['required', Rule::in($withOnboarding ? [1] : [0, 1])],
            'plan_id' => ['nullable', Rule::requiredIf($withOnboarding), 'integer', 'min:1'],
            'commerce_mode' => ['nullable', Rule::prohibitedIf(! $withOnboarding), 'integer', Rule::enum(CommerceMode::class)],
            'owner' => ['nullable', Rule::requiredIf($withOnboarding), 'array:name,phone,email'],
            'owner.name' => [Rule::requiredIf($withOnboarding), 'string', 'min:3', 'max:255'],
            'owner.phone' => [Rule::requiredIf($withOnboarding), 'string', 'regex:/^\+?\d{10,15}$/'],
            'owner.email' => ['nullable', 'email', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => [
                'required',
                'regex:/^\+\d{10,15}$/',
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
