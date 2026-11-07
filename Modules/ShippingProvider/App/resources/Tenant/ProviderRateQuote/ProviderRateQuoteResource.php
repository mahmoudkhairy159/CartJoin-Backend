<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\resources\Tenant\ProviderRateQuote;

use Illuminate\Http\Resources\Json\JsonResource;

class ProviderRateQuoteResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'provider_id' => $this->provider_id,
            'shipment_id' => $this->shipment_id,
            'shipment_tracking_number' => $this->whenLoaded('shipment', fn () => $this->shipment?->tracking_number),
            // Decimal-safe: expose as string (matches Pricing's Money DTO pattern).
            'amount' => (string) $this->amount,
            'currency_id' => $this->currency_id,
            'currency_code' => $this->whenLoaded('currency', fn () => $this->currency?->code),
            'expires_at' => $this->expires_at,
            'metadata' => $this->metadata,
            'is_expired' => (bool) $this->is_expired,
            'provider' => $this->whenLoaded('provider', fn () => [
                'id' => $this->provider->id,
                'code' => $this->provider->code,
                'name' => $this->provider->name,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
