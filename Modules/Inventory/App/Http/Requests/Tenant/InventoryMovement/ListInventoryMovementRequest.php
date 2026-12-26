<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Tenant\InventoryMovement;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Inventory\App\Enums\InventoryMovementType;

final class ListInventoryMovementRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'variantId' => ['sometimes', 'integer', 'min:1'],
            'type' => ['sometimes', 'required', Rule::enum(InventoryMovementType::class)],
            'locationId' => ['sometimes', 'integer', 'min:1'],
            'dateRange' => ['sometimes', 'array', 'list', 'size:2'],
            'dateRange.*' => ['required', 'date'],
            'perPage' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
