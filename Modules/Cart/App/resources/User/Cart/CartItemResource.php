<?php

declare(strict_types=1);

namespace Modules\Cart\App\resources\User\Cart;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Product\App\Enums\ProductStatus;

class CartItemResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'variant_id' => $this->variant_id,
            'quantity' => (int) $this->quantity,
            'unit_price' => (string) $this->unit_price,
            'unit_discount' => (string) $this->unit_discount,
            'tax_amount' => (string) $this->tax_amount,
            'line_total' => (string) $this->line_total,
            'is_available' => $this->isAvailable(),
            'issues' => $this->issues(),
            'variant' => $this->whenLoaded('variant', function () {
                return [
                    'id' => $this->variant->id,
                    'sku' => $this->variant->sku,
                    'price' => (string) $this->variant->price,
                    'is_active' => (bool) $this->variant->is_active,
                    'product' => $this->whenLoaded('variant.product', fn () => [
                        'id' => $this->variant->product->id,
                        'is_active' => $this->variant->product->status === ProductStatus::ACTIVE,
                    ]),
                    'image' => $this->whenLoaded('variant.image', fn () => [
                        'id' => $this->variant->image?->id,
                        'url' => $this->variant->image?->url,
                    ]),
                ];
            }),
        ];
    }
}
