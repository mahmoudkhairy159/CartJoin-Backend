<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

abstract class FlashSaleProductInput extends BaseFormRequest
{
    protected function productRules(bool $creating): array
    {
        $rules = [
            'sale_price' => [...($creating ? [] : ['sometimes']), 'required', 'regex:/^\d{1,8}(\.\d{1,2})?$/D'],
            'stock_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:2147483647'],
            'per_buyer_limit' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:2147483647'],
            'is_active' => ['sometimes', 'boolean'],
        ];

        if ($creating) {
            $rules['variant_id'] = [
                'required',
                'integer',
                Rule::exists('product_variants', 'id')->where('tenant_id', app(TenantContextInterface::class)->id()),
            ];
        }

        return $rules;
    }
}
