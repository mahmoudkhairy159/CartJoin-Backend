<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Filters;

use EloquentFilter\ModelFilter;

class OrderGiftCardRedemptionFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereHas('giftCard', function ($q) use ($search) {
                $q->whereLike('public_id', "%$search%")
                    ->orWhereLike('recipient_name', "%$search%")
                    ->orWhereLike('code_last_four', "%$search%");
            })
                ->orWhereHas('transaction', function ($q) use ($search) {
                    $q->whereLike('idempotency_key', "%$search%")
                        ->orWhereLike('source_event_key', "%$search%");
                });
        });
    }

    public function orderId($id)
    {
        return $this->where('order_id', $id);
    }

    public function giftCardId($id)
    {
        return $this->where('gift_card_id', $id);
    }

    public function amountRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('amount_used', $range);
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
