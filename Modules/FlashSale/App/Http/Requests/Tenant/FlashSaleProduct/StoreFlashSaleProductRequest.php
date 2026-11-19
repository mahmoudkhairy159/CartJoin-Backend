<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct;

class StoreFlashSaleProductRequest extends FlashSaleProductInput
{
    public function rules(): array
    {
        return $this->productRules(true);
    }
}
