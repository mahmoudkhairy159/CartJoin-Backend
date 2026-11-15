<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Vendor\InventoryVariant;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

class IndexInventoryVariantRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
