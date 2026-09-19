<?php

declare(strict_types=1);

namespace Modules\Commission\App\Http\Resources\Admin\Commission;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Picker payload for a captured commission row — deliberately far lighter than
 * `OrderItemCommissionResource`, which carries the whole resolution trace and
 * the base-component breakdown.
 *
 * The label has to be enough for an operator to recognise the exact ledger row
 * they mean without opening it:
 *
 *     #{id} · {order_number} · item #{order_item_id} · {commission_amount} {currency_code}
 *
 * `commission_amount` is a `DECIMAL(10,2)` cast to `decimal:2`, so it is a
 * **string** the whole way through — it is concatenated, never added.
 */
class OrderItemCommissionDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        $parts = ['#'.$this->id];

        $orderNumber = $this->order?->order_number;
        if (is_string($orderNumber) && $orderNumber !== '') {
            $parts[] = $orderNumber;
        }

        if ($this->order_item_id !== null) {
            $parts[] = 'item #'.$this->order_item_id;
        }

        $amount = (string) $this->commission_amount;
        $currencyCode = $this->currency?->code;
        $parts[] = is_string($currencyCode) && $currencyCode !== ''
            ? $amount.' '.$currencyCode
            : $amount;

        return $this->adminDropdownFields(implode(' · ', $parts), false);
    }
}
