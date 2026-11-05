<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Resources\Admin\Payment;

use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Modules\Order\App\Models\Order;

/**
 * Platform-admin payment SHOW payload.
 *
 * Deliberately a separate class from {@see PaymentResource}: the list endpoint
 * and `OrderResource` both embed `PaymentResource::collection(...)`, and the
 * extra keys below include query-backed reads (`affectedOrders()` is a method
 * issuing a fresh query, not a relation). Putting them on the shared resource
 * would turn `GET /orders/{id}` and the payments list into N+1 storms.
 */
class PaymentDetailResource extends PaymentResource
{
    public function toArray($request): array
    {
        $affectedOrders = $this->resource->affectedOrders();

        // array_merge (not `+`) so the widened `order` / `invoice` shapes below
        // genuinely replace the narrow list shapes inherited from the parent.
        return array_merge(parent::toArray($request), [
            // Widened over the list shape: the detail screen names the order's
            // own status and money, not just its number.
            'order' => $this->whenLoaded('order', fn () => $this->order ? [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
                'user_id' => $this->order->user_id,
                'status' => self::enumValue($this->order->status),
                'payment_status' => self::enumValue($this->order->payment_status),
                'grand_total' => (string) $this->order->grand_total,
                'vendor_id' => $this->order->vendor_id,
            ] : null),

            // Same widening for the umbrella invoice of a checkout payment.
            'invoice' => $this->whenLoaded('invoice', fn () => $this->invoice ? [
                'id' => $this->invoice->id,
                'invoice_number' => $this->invoice->invoice_number,
                'status' => self::enumValue($this->invoice->status),
                'grand_total' => (string) $this->invoice->grand_total,
            ] : null),

            // Owning tenant. `name` is an Astrotomic translated attribute and
            // needs `tenant.translations` eager-loaded; `code` is a plain
            // column and the stable fallback.
            'tenant' => $this->whenLoaded('tenant', fn () => $this->tenant ? [
                'id' => $this->tenant->id,
                'name' => $this->tenant->name,
                'code' => $this->tenant->code,
            ] : null),

            // The gateway intent this payment was captured from.
            // `client_secret_reference` and `metadata` are secrets and are
            // never selected, never serialized.
            'payment_intent' => $this->whenLoaded('paymentIntent', fn () => $this->paymentIntent ? [
                'id' => $this->paymentIntent->id,
                'provider' => self::enumValue($this->paymentIntent->provider),
                'provider_intent_id' => $this->paymentIntent->provider_intent_id,
                'status' => self::enumValue($this->paymentIntent->status),
                'amount' => (string) $this->paymentIntent->amount,
                'currency_id' => $this->paymentIntent->currency_id,
                'expires_at' => $this->paymentIntent->expires_at?->toIso8601String(),
            ] : null),

            // Who manually confirmed an offline/manual capture. The morph is
            // unconstrained and carries a raw FQCN (there is no morph map), so
            // the client keeps a "kind #id" fallback when `name` is null.
            'confirmed_by' => $this->confirmed_by_id ? [
                'type' => $this->confirmed_by_type,
                'id' => (int) $this->confirmed_by_id,
                'name' => $this->resource->relationLoaded('confirmedBy')
                    ? self::modelName($this->resource->getRelation('confirmedBy'))
                    : null,
            ] : null,

            // Refunds raised against this payment, newest first.
            'refunds' => $this->whenLoaded('refunds', fn () => $this->refunds->map(static fn ($refund): array => [
                'id' => $refund->id,
                'status' => self::enumValue($refund->status),
                'amount' => (string) $refund->amount,
                'currency_id' => $refund->currency_id,
                'created_at' => $refund->created_at?->toIso8601String(),
            ])->values()),
            'refunds_count' => $this->whenCounted('refunds'),
            // Summed with bcadd over the SAME loaded collection the client
            // renders, so the figure always agrees with the visible list.
            // Money is DECIMAL(12,2) and stays a string end to end.
            'refunds_total' => $this->whenLoaded(
                'refunds',
                fn (): string => $this->refunds->reduce(
                    static fn (string $carry, $refund): string => bcadd($carry, (string) $refund->amount, 2),
                    '0.00'
                )
            ),

            // Every order this payment settles: exactly one for a legacy
            // order-level payment, every child order of the umbrella invoice
            // for a checkout-originated one. Query-backed — see the class
            // docblock for why this key is show-only.
            'affected_orders' => $affectedOrders
                ->map(static fn (Order $order): array => [
                    'id' => $order->id,
                    'order_number' => $order->order_number,
                    'status' => self::enumValue($order->status),
                    'payment_status' => self::enumValue($order->payment_status),
                    'grand_total' => (string) $order->grand_total,
                    'vendor_id' => $order->vendor_id,
                ])
                ->values()
                ->all(),
            'affected_order_ids' => $this->resource->affectedOrderIds(),

            // Retained value after refunds. Never float arithmetic.
            'net_amount' => bcsub((string) $this->amount, (string) $this->refunded_amount, 2),
        ]);
    }

    private static function enumValue(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }

    /**
     * Null-safe name read for an unconstrained morph target, which may be
     * missing entirely or be a model that has no `name` attribute at all.
     */
    private static function modelName(?Model $model): ?string
    {
        $name = $model?->name;

        return is_string($name) && $name !== '' ? $name : null;
    }
}
