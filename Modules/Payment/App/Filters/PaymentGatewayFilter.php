<?php

declare(strict_types=1);

namespace Modules\Payment\App\Filters;

use Modules\Payment\App\Enums\PaymentGatewayProviderCode;
use EloquentFilter\ModelFilter;

class PaymentGatewayFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('label', "%$search%")
                ->orWhereIn('provider', array_map(
                    static fn (PaymentGatewayProviderCode $case): int => $case->value,
                    array_filter(PaymentGatewayProviderCode::cases(), static fn ($case): bool => str_contains($case->wireName(), strtolower($search)))
                ))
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
        return $this->where('provider', PaymentGatewayProviderCode::tryFromWire($provider)?->value ?? 0);
    }

    public function isActive($value)
    {
        // PHP truthiness is not HTTP boolean parsing — "false" and "0" as
        // query-string values must resolve to false, not (bool) true (BUG-015).
        $parsed = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

        if ($parsed === null) {
            return $this;
        }

        return $this->where('is_active', $parsed);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
