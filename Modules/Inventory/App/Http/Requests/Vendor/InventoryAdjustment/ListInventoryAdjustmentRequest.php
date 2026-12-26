<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Vendor\InventoryAdjustment;

use Illuminate\Validation\Rule;
use Modules\BaseModule\App\Http\Requests\BaseFormRequest;
use Modules\Inventory\App\Enums\InventoryAdjustmentStatus;

final class ListInventoryAdjustmentRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::enum(InventoryAdjustmentStatus::class)],
            'locationId' => ['sometimes', 'integer', 'min:1'],
            'dateRange' => ['sometimes', 'array', 'list', 'size:2'],
            'dateRange.*' => ['required', 'date'],
            'perPage' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
