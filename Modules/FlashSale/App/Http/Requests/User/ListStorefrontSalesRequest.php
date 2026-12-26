<?php

declare(strict_types=1);

namespace Modules\FlashSale\App\Http\Requests\User;

final class ListStorefrontSalesRequest extends StorefrontSaleRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function pageSize(): int
    {
        return min(30, (int) $this->validated('per_page', 10));
    }
}
