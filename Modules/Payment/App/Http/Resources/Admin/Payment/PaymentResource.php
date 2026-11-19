<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Resources\Admin\Payment;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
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
            'tenant_id' => $this->tenant_id,
            'order_id' => $this->order_id,
            'invoice_id' => $this->invoice_id,
            'payment_intent_id' => $this->payment_intent_id,
            'provider' => $provider,
            'provider_transaction_id' => $this->provider_transaction_id,
            'amount' => (string) $this->amount,
            'order_payment' => $this->when(
                array_key_exists('order_external_amount', $this->resource->getAttributes()),
                $this->orderPayment(...),
            ),
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency ? [
                'id' => $this->currency->id,
                'name' => $this->currency->name,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
            ] : null),
            'status' => $status,
            'refunded_amount' => (string) $this->refunded_amount,
            'paid_at' => $this->paid_at?->toIso8601String(),
            'refunded_at' => $this->refunded_at?->toIso8601String(),
            'metadata' => $this->metadata === null ? null : Arr::except($this->metadata, ['redirect_url']),
            // proof_path is hidden on the model and never serialized as a URL.
            'has_proof' => ! empty($this->resource->getRawOriginal('proof_path')),
            // Embedded owner context (list endpoint eager-loads `order`).
            'order' => $this->whenLoaded('order', fn () => $this->order ? [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'user_id' => $this->order->user_id,
            ] : null),
            // 079: checkout payments charge the umbrella invoice (order_id null).
            'invoice' => $this->whenLoaded('invoice', fn () => $this->invoice ? [
                'id' => $this->invoice->id,
                'invoice_number' => $this->invoice->invoice_number,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    private function orderPayment(): array
    {
        $direct = $this->order_id !== null;
        $allocation = $this->resource->getAttribute('order_external_amount');
        $invoice = $this->resource->relationLoaded('invoice') ? $this->resource->getRelation('invoice') : null;

        return [
            'scope' => match (true) {
                $direct => 'direct_order',
                $allocation !== null => 'allocated_invoice',
                default => 'shared_invoice',
            },
            'invoice_amount' => $direct ? null : (string) $this->amount,
            'invoice_total' => $direct ? null : $invoice?->grand_total,
            'order_amount' => $direct ? (string) $this->amount : $allocation,
        ];
    }
}
