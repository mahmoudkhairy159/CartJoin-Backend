<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\Attribute;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Product\App\Enums\AttributeType;

class StoreAttributeRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $tenantId = $this->resolvedTenantId();
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        // `name` is translatable — validated per locale.
        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
        }

        $rules['type'] = ['required', 'integer', 'in:'.implode(',', AttributeType::values())];
        $rules['attribute_group_id'] = ['nullable', 'integer', Rule::exists('attribute_groups', 'id')->where('tenant_id', $tenantId)];
        $rules['is_filterable'] = ['nullable', 'in:0,1,true,false'];
        $rules['is_required'] = ['nullable', 'in:0,1,true,false'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1'];

        // Inline values are created via the separate attribute-values endpoints;
        // each value's label/value are translatable and validated there.
        $rules['values'] = ['nullable', 'array'];
        $rules['values.*.color_hex'] = ['nullable', 'string', 'max:7'];
        $rules['values.*.sort_order'] = ['nullable', 'integer', 'min:0'];
        foreach ($supportedLocales as $locale) {
            $rules["values.*.$locale.label"] = ['required_with:values', 'string', 'max:255'];
            $rules["values.*.$locale.value"] = ['required_with:values', 'string', 'max:255'];
        }

        return $rules;
    }

    protected function resolvedTenantId(): ?int
    {
        foreach (['tenant-api', 'user-api', 'vendor-api'] as $guard) {
            if (Auth::guard($guard)->check()) {
                return (int) Auth::guard($guard)->user()->tenant_id;
            }
        }

        return null;
    }
}
