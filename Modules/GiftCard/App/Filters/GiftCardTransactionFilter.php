<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Filters;

use EloquentFilter\ModelFilter;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;

class GiftCardTransactionFilter extends ModelFilter
{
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
}
