<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Admin\Order;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Picker payload for an order. Intentionally **not** `OrderResource`: that one
 * embeds the buyer, the addresses, the status history and the payments — a
 * dropdown has no business shipping customer PII to populate a list of
 * choices. The label is the order number plus its total, which is what an
 * operator recognises:
 *
 *     {order_number} — {grand_total} {currency_code}
 *
 * `grand_total` is `DECIMAL(10,2)` cast to `decimal:2` — a **string** end to
 * end, concatenated and never added.
 */
class OrderDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        $label = (string) $this->order_number;
        $total = (string) $this->grand_total;
        $currencyCode = $this->currency?->code;

        if ($total !== '') {
            $label .= ' — '.$total;

            if (is_string($currencyCode) && $currencyCode !== '') {
                $label .= ' '.$currencyCode;
            }
        }

        return $this->adminDropdownFields($label, false);
    }
}
