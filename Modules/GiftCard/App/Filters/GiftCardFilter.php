<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Filters;

use App\Support\ListDateRange;
use EloquentFilter\ModelFilter;
use Modules\GiftCard\App\Enums\GiftCardStatus;
use Modules\GiftCard\App\Enums\GiftCardType;

class GiftCardFilter extends ModelFilter
{
    public function search($search): static
    {
        return $this->where(function ($q) use ($search) {
            $q->whereLike('public_id', "%$search%")
                ->orWhereLike('recipient_name', "%$search%")
                ->orWhereLike('recipient_email', "%$search%")
                ->orWhereLike('code_prefix', "%$search%")
                ->orWhereLike('code_last_four', "%$search%")
                ->orWhereLike('gift_message', "%$search%")
                ->orWhereHas('tenant', function ($q) use ($search) {
                    $q->whereTranslationLike('name', "%$search%")
                        ->orWhereLike('code', "%$search%");
                });
        });
    }

    public function status($status)
    {
        return $this->where('lifecycle_status', GiftCardStatus::fromKey($status)->value);
    }

    public function type($type)
    {
        return $this->where('card_type', GiftCardType::fromKey($type)->value);
    }

    public function currencyId($id)
    {
        return $this->where('currency_id', $id);
    }

    public function purchaserUserId($id)
    {
        return $this->where('purchaser_user_id', $id);
    }

    public function ownerUserId($id)
    {
        return $this->where('owner_user_id', $id);
    }

    public function orderId($id)
    {
        return $this->where('order_id', $id);
    }

    public function amountRange($range): static
    {
        if (is_array($range) && count($range) === 2) {
            return $this->whereBetween('current_balance', $range);
        }

        return $this;
    }

    public function dateRange($dates): static
    {
        if (is_array($dates) && count($dates) === 2) {
            ListDateRange::apply($this, $dates);
        }

        return $this;
    }

    public function tenantId($id): static
    {
        return $this->where('tenant_id', $id);
    }
}
