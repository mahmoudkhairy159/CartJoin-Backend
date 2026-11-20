<?php

declare(strict_types=1);

namespace Modules\Cms\App\Http\Requests\Tenant\NavigationMenu;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Cms\App\Traits\ValidatesNavigationMenuItems;

class UpdateNavigationMenuRequest extends BaseFormRequest
{
    use ValidatesNavigationMenuItems;

    /**
     * Sending `items` replaces the whole item set; omitting the key leaves the
     * existing items untouched.
     */
    public function rules(): array
    {
        $rules = [
            'location' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/',
                Rule::unique('navigation_menus', 'location')
                    ->where('tenant_id', $this->resolvedTenantId())
                    ->ignore($this->route('id')),
            ],
            'is_active' => ['sometimes', 'required', 'in:0,1'],
            'revision' => ['sometimes', 'required', 'integer', 'min:0'],
        ];

        foreach (core()->getSupportedLanguagesKeys() as $locale) {
            $rules[$locale.'.name'] = ['sometimes', 'required', 'string', 'max:255'];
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
