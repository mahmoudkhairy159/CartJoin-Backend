<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Vendor\Order;

use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
{
    /**
     * Vendor order-item resource.
     * No PII fields exist on order items — this resource simply
     * exposes the line-item snapshot fields.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'variant_id' => $this->variant_id,
            'product_id' => $this->product_id,
            'product_name' => $this->product_name,
            'variant_name' => $this->variant_name,
            'sku' => $this->sku,
            'unit_price' => $this->unit_price,
            'unit_discount' => $this->unit_discount,
            'tax_amount' => $this->tax_amount,
            'quantity' => $this->quantity,
            'line_total' => $this->line_total,
            'image_url' => $this->image_url,
        ];
    }
}
