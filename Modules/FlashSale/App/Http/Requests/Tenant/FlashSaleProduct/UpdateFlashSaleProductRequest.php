<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\Tenant\FlashSaleProduct;

class UpdateFlashSaleProductRequest extends FlashSaleProductInput
{
    public function rules(): array
    {
        return $this->productRules(false);
    }
}
