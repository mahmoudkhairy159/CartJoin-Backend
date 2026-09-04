<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Filters;

use EloquentFilter\ModelFilter;

class InventoryAdjustmentItemFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('adjustment', function ($q) use ($search) {
                $q->whereLike('reason', "%$search%")
                    ->orWhereLike('notes', "%$search%");
            });
        });
    }

    public function adjustmentId($id)
    {
        return $this->where('adjustment_id', $id);
    }

    public function variantId($id)
    {
        return $this->where('variant_id', $id);
    }
}
