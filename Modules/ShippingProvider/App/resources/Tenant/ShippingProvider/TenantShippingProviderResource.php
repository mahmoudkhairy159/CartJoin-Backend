<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\resources\Tenant\ShippingProvider;

use Illuminate\Http\Resources\Json\JsonResource;

class TenantShippingProviderResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'provider_id' => $this->provider_id,
            'is_active' => $this->is_active ? 1 : 0,
            'vendor_label_purchase_enabled' => (int) $this->vendor_label_purchase_enabled,
            // Credentials are NEVER serialized — write-only field (R3).
            'has_credentials' => (bool) $this->has_credentials,
            'provider' => $this->whenLoaded('provider', fn () => [
                'id' => $this->provider->id,
                'code' => $this->provider->code,
                'name' => $this->provider->name,
                'supports_labels' => (int) $this->provider->supports_labels,
                'supports_tracking' => (int) $this->provider->supports_tracking,
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
