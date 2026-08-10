<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\NavigationMenu;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Cms\App\Traits\ValidatesNavigationMenuItems;

class StoreNavigationMenuRequest extends BaseFormRequest
{
    use ValidatesNavigationMenuItems;

    /**
     * A per-locale slug is derived from that locale's name when omitted.
     */
    protected function prepareForValidation(): void
    {
        $payload = [];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $translation = $this->input($locale);

            if (! is_array($translation)) {
                continue;
            }

            if (empty($translation['slug']) && ! empty($translation['name'])) {
                $translation['slug'] = Str::slug((string) $translation['name']);
                $payload[$locale] = $translation;
            }
        }

        if ($payload !== []) {
            $this->merge($payload);
        }
    }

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
                'regex:/^[a-z0-9]+(?:_[a-z0-9]+)*$/',
                Rule::unique('navigation_menus', 'location')
                    ->where('tenant_id', $this->resolvedTenantId()),
            ],
            'is_active' => ['nullable', 'in:0,1'],
        ];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.name'] = ['required', 'string', 'max:255'];
            $rules[$locale.'.slug'] = ['required', 'string', 'max:255'];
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
