<?php

declare(strict_types=1);

namespace Modules\Payment\App\Filters;

use EloquentFilter\ModelFilter;

class PaymentEventFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('provider', "%$search%")
                ->orWhereLike('event_type', "%$search%")
                ->orWhereLike('provider_event_id', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function provider($provider)
    {
        return $this->where('provider', $provider);
    }

    public function eventType($type)
    {
        return $this->where('event_type', $type);
    }

    public function processed($value)
    {
        // See PaymentGatewayFilter::isActive() — PHP truthiness is not HTTP
        // boolean parsing; "false"/"0" must resolve to false (BUG-015).
        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($parsed === null) {
            return $this;
        }

        return $this->where('processed', $parsed);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
