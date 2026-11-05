<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Admin\OrderItem;

use App\Traits\AdminDropdownResourceTrait;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Picker payload for one order line.
 *
 *     {product_name} · {variant_name} · SKU {sku} · ×{quantity}
 *
 * Every part is a snapshot column on `order_items` itself, so the label
 * survives the product being renamed or deleted — and no join is needed.
 * `image_url` is the line's own snapshot thumbnail, which `app-entity-select`
 * renders beside the name. No buyer data appears here; the list is always
 * scoped to a single order anyway.
 */
class OrderItemDropdownResource extends JsonResource
{
    use AdminDropdownResourceTrait;

    public function toArray($request): array
    {
        $parts = [];

        foreach ([$this->product_name, $this->variant_name] as $part) {
            if (is_string($part) && $part !== '') {
                $parts[] = $part;
            }
        }

        if (is_string($this->sku) && $this->sku !== '') {
            $parts[] = 'SKU '.$this->sku;
        }

        $parts[] = '×'.(int) $this->quantity;

        return $this->adminDropdownFields(implode(' · ', $parts), true, $this->image_url);
    }
}
