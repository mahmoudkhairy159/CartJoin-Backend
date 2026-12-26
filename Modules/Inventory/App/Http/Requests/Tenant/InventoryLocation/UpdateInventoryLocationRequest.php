<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Http\Requests\Tenant\InventoryLocation;

class UpdateInventoryLocationRequest extends InventoryLocationRequest
{
    public function rules(): array
    {
        return $this->locationRules((int) $this->route('id'));
    }
}
