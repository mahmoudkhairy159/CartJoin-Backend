<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Filters;

use EloquentFilter\ModelFilter;

class InventoryAdjustmentItemFilter extends ModelFilter
{
    public function adjustmentId($id)
    {
        return $this->where('adjustment_id', $id);
    }

    public function variantId($id)
    {
        return $this->where('variant_id', $id);
    }
}
