<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Filters;

use EloquentFilter\ModelFilter;

class ReturnShipmentFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('carrier', "%$search%")
                ->orWhereLike('tracking_number', "%$search%")
                ->orWhereHas('returnRequest', function ($q) use ($search) {
                    $q->whereLike('return_number', "%$search%")
                        ->orWhereLike('reason', "%$search%");
                });
        });
    }

    public function returnRequestId($id)
    {
        return $this->where('return_request_id', $id);
    }

    public function carrier($carrier)
    {
        return $this->where('carrier', $carrier);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
