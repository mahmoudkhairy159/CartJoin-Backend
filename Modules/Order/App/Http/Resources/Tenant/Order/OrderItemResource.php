<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Tenant\Order;

use Illuminate\Http\Resources\Json\JsonResource;

class OrderItemResource extends JsonResource
{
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
            'price_list_snapshot' => $this->when($this->price_list_snapshot !== null, $this->price_list_snapshot),
            'image_url' => $this->image_url,
        ];
    }
}
