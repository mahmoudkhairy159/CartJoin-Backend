<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Tenant\InventoryBalance;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class ListInventoryBalanceRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'variantId' => ['sometimes', 'integer', 'min:1'],
            'locationId' => ['sometimes', 'integer', 'min:1'],
            'lowStock' => ['sometimes', 'boolean'],
            'perPage' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
