<?php

declare(strict_types=1);

namespace Modules\Pricing\App\resources\User\PriceQuote;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

class PriceQuoteResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'variant_id' => $this->variantId,
            'quantity' => $this->source['base']['quantity'] ?? null,
            'base' => $this->base->amount,
            'gross' => $this->gross->amount,
            'discount' => $this->discount->amount,
            'tax' => $this->tax->amount,
            'subtotal' => $this->subtotal->amount,
            'currency' => $this->currency,
            'tax_mode' => $this->taxMode,
            'resolved' => $this->source['resolved'] ?? true,
            'source' => $this->publicSource(),
        ];
    }

    private function publicSource(): array
    {
        $source = Arr::only($this->source, ['resolved']);
        foreach ([
            'base' => ['variant_id', 'unit_price', 'quantity', 'rule'],
            'flash_sale' => ['applied', 'flash_sale_id', 'flash_sale_product_id', 'sale_price', 'discount_amount', 'allows_stacking', 'reason', 'rule'],
            'promotion' => ['applied', 'reward_type', 'discount_amount', 'is_stackable', 'suppresses_coupon', 'reason', 'rule'],
            'coupon' => ['applied', 'coupon_code', 'discount_amount', 'reason', 'type', 'rule'],
            'tax' => ['applied', 'rate', 'tax_mode', 'tax_amount'],
        ] as $stage => $fields) {
            if (isset($this->source[$stage])) {
                $source[$stage] = Arr::only($this->source[$stage], $fields);
            }
        }

        if (isset($this->source['flash_sale']['offer'])) {
            $source['flash_sale']['offer'] = Arr::only($this->source['flash_sale']['offer'], [
                'campaign_id', 'enrollment_id', 'sale_price', 'remaining_quantity', 'per_buyer_limit',
                'starts_at', 'ends_at', 'applied', 'reason',
            ]);
        }

        return $source;
    }
}
