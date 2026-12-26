<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Tenant\InventoryLocation;

class StoreInventoryLocationRequest extends InventoryLocationRequest
{
    public function rules(): array
    {
        return $this->locationRules();
    }
}
