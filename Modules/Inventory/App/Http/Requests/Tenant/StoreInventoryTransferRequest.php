<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Tenant;

use Modules\BaseModule\App\Http\Requests\BaseFormRequest;

final class StoreInventoryTransferRequest extends BaseFormRequest
{
    public function rules(): array
    {
        return [
            'idempotency_key' => ['required', 'uuid'],
            'variant_id' => ['required', 'integer', 'min:1'],
            'from_location_id' => ['required', 'integer', 'min:1'],
            'to_location_id' => ['required', 'integer', 'min:1', 'different:from_location_id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];
    }
}
