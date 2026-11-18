<?php

declare(strict_types=1);

namespace Modules\Pricing\App\resources\User\PriceQuote;

use Illuminate\Http\Resources\Json\JsonResource;

class PriceQuoteResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'variant_id' => $this->variantId,
            'quantity' => $this->quantity ?? null,
            'base' => $this->base->amount,
            'gross' => $this->gross->amount,
            'discount' => $this->discount->amount,
            'tax' => $this->tax->amount,
            'subtotal' => $this->subtotal->amount,
            'currency' => $this->currency,
            'tax_mode' => $this->taxMode,
            'resolved' => $this->source['resolved'] ?? true,
            'source' => $this->source,
        ];
    }
}
