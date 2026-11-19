<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Resources\Api\Payment;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Gateways\TestPaymobGateway;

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
            'invoice_id' => $this->invoice_id,
            'retry_available' => $this->status === PaymentStatus::FAILED && $this->resource->relationLoaded('invoice') && $this->invoice && $this->invoice->status === InvoiceStatus::ISSUED && $this->invoice->orders->contains(fn ($order) => $order->status !== OrderStatus::CANCELLED),
            'invoice_number' => $this->whenLoaded('invoice', fn () => $this->invoice?->invoice_number),
            'retry_order_id' => $this->whenLoaded('invoice', fn () => $this->invoice?->orders->first(fn ($order) => $order->status !== OrderStatus::CANCELLED)?->id),
            'currency' => $this->whenLoaded('currency', fn () => $this->currency?->code),
            'provider_label' => $this->provider->label(),
            'status_label' => $this->status->label(),
            'test_actions_available' => ($this->metadata['is_test'] ?? false) === true && TestPaymobGateway::enabled() && $this->status === PaymentStatus::PENDING,
            'provider' => $provider,
            'amount' => (string) $this->amount,
            'is_test' => ($this->metadata['is_test'] ?? false) === true,
            'status' => $status,
            'paid_at' => $this->paid_at?->toIso8601String(),
            // proof_path is hidden on the model and never serialized as a URL.
            'has_proof' => ! empty($this->resource->getRawOriginal('proof_path')),
            'proof_expires_at' => $this->metadata['proof_expires_at'] ?? null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
