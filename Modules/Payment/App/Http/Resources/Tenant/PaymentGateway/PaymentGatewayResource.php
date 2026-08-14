<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Resources\Tenant\PaymentGateway;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Payment\App\Enums\PaymentGatewayProvider;

/**
 * Tenant-facing PaymentGateway resource.
 *
 * SECURITY: `config` is listed in $hidden on the model and is NEVER included
 * here. Only a boolean `has_config` flag is exposed.
 */
class PaymentGatewayResource extends JsonResource
{
    public function toArray($request): array
    {
        // `provider` is cast to PaymentGatewayProvider on the model, so it is
        // already an enum instance here — casting it to string would TypeError
        // on PHP's non-stringable backed enums (BUG-011).
        $provider = $this->provider instanceof PaymentGatewayProvider
            ? $this->provider
            : PaymentGatewayProvider::tryFrom((string) $this->provider);

        return [
            'id' => $this->id,
            'provider' => $provider?->value,
            'provider_label' => $provider?->label(),
            'label' => $this->label,
            'is_active' => (bool) $this->is_active,
            'has_config' => (bool) $this->has_config,
            'sort_order' => $this->sort_order,
            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),
        ];
    }
}
