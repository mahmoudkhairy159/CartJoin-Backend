<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Http\Requests\Admin;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Subscription\App\Support\PackageFeatureCatalog;

final class StorePlanRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return ['slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9-]+$/'],
            'version' => ['required', 'integer', 'min:1', Rule::unique('subscription_plans', 'version')->where('slug', $this->input('slug'))->ignore((int) $this->route('id'))],
            'family_key' => ['sometimes', 'nullable', 'string', 'max:100', 'regex:/^[a-z0-9-]+$/'],
            'draft_revision' => ['sometimes', 'integer', 'min:1'],
            'billing_cycle' => ['required', 'integer', 'in:1,2'], 'currency_code' => ['required', 'string', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'price' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'trial_days' => ['required', 'integer', 'min:0', 'max:90'], 'grace_days' => ['required', 'integer', 'min:0', 'max:30'],
            'max_products' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'max_vendors' => ['nullable', 'integer', 'min:0', 'max:1000000'], 'max_staff' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'max_branches' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'max_orders' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'marketplace_enabled' => ['required', 'boolean'], 'is_published' => ['required', 'boolean'], 'is_active' => ['required', 'boolean'], 'is_test' => ['required', 'boolean'],
            'feature_keys' => ['sometimes', 'array', 'list', 'max:'.count(PackageFeatureCatalog::keys())],
            'feature_keys.*' => ['required', 'string', 'distinct:strict', Rule::in(PackageFeatureCatalog::keys())],
            'en' => ['required', 'array'], 'en.name' => ['required', 'string', 'max:255'], 'en.description' => ['nullable', 'string', 'max:5000'],
            'ar' => ['required', 'array'], 'ar.name' => ['required', 'string', 'max:255'], 'ar.description' => ['nullable', 'string', 'max:5000']];
    }
}
