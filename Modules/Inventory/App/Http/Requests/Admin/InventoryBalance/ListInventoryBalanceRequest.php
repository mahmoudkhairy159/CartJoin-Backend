<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Admin\InventoryBalance;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ListInventoryBalanceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'tenantId' => ['sometimes', 'integer', 'min:1'],
            'vendorId' => ['sometimes', 'integer', 'min:1'],
            'productId' => ['sometimes', 'integer', 'min:1'],
            'variantId' => ['sometimes', 'integer', 'min:1'],
            'locationId' => ['sometimes', 'integer', 'min:1'],
            'lowStock' => ['sometimes', 'boolean'],
            'perPage' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
