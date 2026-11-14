<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Resources\Vendor\Payment;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentStatus;

/**
 * Vendor PII/gateway-redacted payment resource — the embed behind
 * `Order\Resources\Vendor\Order\OrderResource::payments`.
 *
 * Emits only what a vendor needs to reconcile an order's money trail:
 * provider, amount, status and refund figures. Deliberately omitted
 * (structural, not conditional):
 *
 *  - `payment_intent_id` / `provider_transaction_id` — gateway
 *    identifiers are platform-side reconciliation data.
 *  - `metadata` / `has_proof` — raw gateway payloads and proof files are
 *    tenant/admin surfaces.
 *  - `user` / `order.owner` context — the vendor already owns the order;
 *    buyer identity stays redacted per the vendor order resource policy.
 *
 * There is no vendor payments route: this resource is only reachable via
 * the order embed (`whenLoaded('payments')` in `findOneForVendor()`).
 */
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
            'provider' => $provider,
            'amount' => (string) $this->amount,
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
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
