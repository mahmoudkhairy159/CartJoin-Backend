<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Resources\Api\Payment;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;

class PaymentResource extends JsonResource
{
    public function toArray($request): array
    {
        $provider = $this->when(
            isset($this->provider),
            fn () => $this->provider instanceof PaymentGatewayProvider
                ? $this->provider->value
                : (string) $this->provider
        );

        $status = $this->when(
            isset($this->status),
            fn () => $this->status instanceof PaymentStatus
                ? $this->status->value
                : (string) $this->status
        );

        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'provider' => $provider,
            'amount' => (string) $this->amount,
            'status' => $status,
            'paid_at' => $this->paid_at?->toIso8601String(),
            // proof_path is hidden on the model and never serialized as a URL.
            'has_proof' => ! empty($this->resource->getRawOriginal('proof_path')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
