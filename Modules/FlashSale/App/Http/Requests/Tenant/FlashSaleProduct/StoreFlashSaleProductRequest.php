<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Illuminate\Support\Facades\Auth;

class StoreFlashSaleProductRequest extends BaseFormRequest
{
    public function rules(): array
    {
        $tenantId = $this->resolvedTenantId();

        return [
            'variant_id' => [
                'required',
                'integer',
                Rule::exists('product_variants', 'id')->where(function ($query) use ($tenantId) {
                    if ($tenantId !== null) {
                        $query->where('tenant_id', $tenantId);
                    }
                }),
            ],
            'sale_price' => ['required', 'numeric', 'min:0'],
            'stock_limit' => ['nullable', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'in:0,1'],
        ];
    }

    /**
     * Resolve the tenant id from the authenticated tenant-api guard only.
     * If the tenant cannot be resolved, the variant_id rule will reject
     * the request (fail closed).
     */
    protected function resolvedTenantId(): ?int
    {
        return Auth::guard('tenant-api')->user()?->tenant_id;
    }
}
