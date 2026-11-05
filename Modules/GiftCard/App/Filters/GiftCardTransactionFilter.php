<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;

class GiftCardTransactionFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('idempotency_key', "%$search%")
                ->orWhereLike('source_event_key', "%$search%")
                ->orWhereHas('giftCard', function ($q) use ($search) {
                    $q->whereLike('public_id', "%$search%")
                        ->orWhereLike('recipient_name', "%$search%")
                        ->orWhereLike('code_last_four', "%$search%");
                })
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function type($type)
    {
        return $this->where('entry_type', GiftCardTransactionType::fromKey($type)->value);
    }

    public function giftCardId($id)
    {
        return $this->where('gift_card_id', $id);
    }

    public function amountRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('amount', $range);
        }

        return $this;
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            return $this->whereBetween('created_at', $dates);
        }

        return $this;
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }
}
