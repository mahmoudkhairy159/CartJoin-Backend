<?php

declare(strict_types=1);

namespace Modules\Product\App\Http\Requests\Tenant\AttributeValue;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class StoreAttributeValueRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $tenantId = $this->resolvedTenantId();
        $supportedLocales = core()->getSupportedLanguagesKeys();
        $rules = [];

        // `label` and `value` are translatable — validated per locale.
        foreach ($supportedLocales as $locale) {
            $rules[$locale.'.label'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.value'] = ['required', 'string', 'max:255'];
        }

        $rules['attribute_id'] = ['required', 'integer', Rule::exists('attributes', 'id')->where('tenant_id', $tenantId)];
        $rules['color_hex'] = ['nullable', 'string', 'max:7'];
        $rules['sort_order'] = ['nullable', 'integer', 'min:1'];

        return $rules;
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
