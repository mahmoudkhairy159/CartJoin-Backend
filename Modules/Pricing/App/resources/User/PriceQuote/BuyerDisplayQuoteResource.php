<?php

declare(strict_types=1);

namespace Modules\Pricing\App\resources\User\PriceQuote;

use Illuminate\Http\Resources\Json\JsonResource;

final class BuyerDisplayQuoteResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'variant_id' => $this->variantId,
            'quantity' => $this->quantity,
            'payable_unit_amount' => $this->payableUnitAmount,
            'payable_currency' => $this->payableCurrency,
            'display_unit_amount' => $this->displayUnitAmount,
            'display_currency' => $this->displayCurrency,
            'evaluated_at' => $this->evaluatedAt,
            'flash_applied' => $this->flashApplied,
            'flash_ends_at' => $this->flashEndsAt,
            'quantity_breaks' => $this->quantityBreaks,
        ];
    }
}
