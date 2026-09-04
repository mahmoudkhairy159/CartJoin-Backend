<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Filters;

use EloquentFilter\ModelFilter;

class LoyaltyTransactionFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('notes', "%$search%")
                ->orWhereLike('public_id', "%$search%")
                ->orWhereLike('idempotency_key', "%$search%")
                ->orWhereLike('source_event_key', "%$search%")
                ->orWhereHas('loyaltyAccount', function ($q) use ($search) {
                    $q->whereLike('public_id', "%$search%")
                        ->orWhereHas('user', function ($q) use ($search) {
                            $q->whereLike('name', "%$search%")
                                ->orWhereLike('email', "%$search%")
                                ->orWhereLike('phone', "%$search%");
                        });
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function type($type)
    {
        return $this->where('type', $type);
    }

    public function tenantId($id)
    {
        return $this->where('tenant_id', $id);
    }

    public function loyaltyAccountId($id)
    {
        return $this->where('loyalty_account_id', $id);
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }
}
