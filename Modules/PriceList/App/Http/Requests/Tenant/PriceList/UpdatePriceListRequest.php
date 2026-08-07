<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Requests\Tenant\PriceList;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class UpdatePriceListRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $tenantId = $this->resolvedTenantId();

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'currency_id' => [
                'sometimes',
                'required',
                'integer',
                Rule::exists('currencies', 'id')->where('is_active', 1),
            ],
            'user_group_id' => [
                'nullable',
                'integer',
                Rule::exists('user_groups', 'id')->when(
                    $tenantId !== null,
                    fn ($rule) => $rule->where('tenant_id', $tenantId),
                ),
            ],
            'is_active' => ['sometimes', 'boolean'],
            'valid_from' => ['nullable', 'date'],
            'valid_to' => ['nullable', 'date', 'after_or_equal:valid_from'],
        ];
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
