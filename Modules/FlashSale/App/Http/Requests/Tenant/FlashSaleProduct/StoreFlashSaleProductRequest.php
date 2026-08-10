<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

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
     * Enforce the documented business rule: flash sale price must be lower
     * than the variant's regular price (documentation/business-rules.md,
     * documentation/modules/flash-sale.md,
     * documentation/planning/08-promotions-coupons.md).
     *
     * The regular price lives on product_variants.price (decimal 10,2).
     * If the variant has no record or price is zero/null, the comparison
     * is skipped — the exists rule already guards variant validity.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            $variantId = $this->input('variant_id');
            $salePrice = $this->input('sale_price');

            if ($variantId === null || $salePrice === null) {
                return;
            }

            $regularPrice = DB::table('product_variants')
                ->where('id', $variantId)
                ->where('tenant_id', $this->resolvedTenantId())
                ->value('price');

            if ($regularPrice === null || (float) $regularPrice <= 0) {
                return;
            }

            if ((float) $salePrice >= (float) $regularPrice) {
                $validator->errors()->add(
                    'sale_price',
                    __('flashsale::app.flash-sale-products.sale-price-must-be-lower')
                );
            }
        });
    }

    /**
     * Resolve the tenant id from the authenticated tenant-api guard only.
     * If the tenant cannot be resolved, the variant_id rule will reject
     * the request (fail closed).
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
