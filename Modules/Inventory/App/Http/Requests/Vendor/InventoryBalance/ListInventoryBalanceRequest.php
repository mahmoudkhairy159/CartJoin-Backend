<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Vendor\InventoryBalance;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ListInventoryBalanceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'productId' => ['sometimes', 'integer', 'min:1'],
            'variantId' => ['sometimes', 'integer', 'min:1'],
            'locationId' => ['sometimes', 'integer', 'min:1'],
            'lowStock' => ['sometimes', 'boolean'],
            'dateRange' => ['sometimes', 'array', 'list', 'size:2'],
            'dateRange.*' => ['required', 'date'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
            'perPage' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
