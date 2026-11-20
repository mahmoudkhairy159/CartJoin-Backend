<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\NavigationMenu;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Cms\App\Traits\ValidatesNavigationMenuItems;

class StoreNavigationMenuRequest extends BaseFormRequest
{
    use ValidatesNavigationMenuItems;

    /**
     * tenant_id is stamped from the authenticated guard, never accepted here.
     * `location` is the machine key a storefront renders against
     * (e.g. "header", "footer") and is unique per tenant.
     */
    public function rules(): array
    {
        $rules = [
            'location' => [
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/',
                Rule::unique('navigation_menus', 'location')
                    ->where('tenant_id', $this->resolvedTenantId()),
            ],
            'is_active' => ['nullable', 'in:0,1'],
        ];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.slug'] = ['sometimes', 'required', 'string', 'max:255'];
        }

        return array_merge($rules, $this->itemRules());
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(fn (Validator $v) => $this->validateItemLinkOwnership($v));
    }

    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
