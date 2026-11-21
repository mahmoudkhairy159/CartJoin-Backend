<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Resources\Admin\Refund;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;

class RefundResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            // Embedded owning tenant (show + list eager-load it). `name` is an
            // Astrotomic translated attribute; `code` is a plain column and a
            // stable fallback when no translation exists for the active locale.
            'tenant' => $this->whenLoaded('tenant', fn () => $this->tenant ? [
                'id' => $this->tenant->id,
                'name' => $this->tenant->name,
                'code' => $this->tenant->code,
            ] : null),
            'order_id' => $this->order_id,
            // Embedded order so the UI can render the human order number
            // instead of "#<id>".
            'order' => $this->whenLoaded('order', fn () => $this->order ? [
                'id' => $this->order->id,
                'order_number' => $this->order->order_number,
            ] : null),
            // The umbrella invoice, reached through the order: there is no
            // `refunds.invoice_id` column (see Refund::invoice()) and
            // `orders.invoice_id` is NULLABLE, so this is legitimately null for
            // an order that was never invoiced.
            'invoice' => $this->whenOrderRelationLoaded('invoice', fn () => $this->order?->invoice ? [
                'id' => $this->order->invoice->id,
                'invoice_number' => $this->order->invoice->invoice_number,
            ] : null),
            // The buyer — refunds carry no user_id of their own, ownership is
            // derived through the order.
            'user' => $this->whenOrderRelationLoaded('user', fn () => $this->order?->user ? [
                'id' => $this->order->user->id,
                'name' => $this->order->user->name,
                'email' => $this->order->user->email,
            ] : null),
            // Owning vendor; null means the order is platform-owned. `name` is
            // translatable, `slug` is the plain-column fallback.
            'vendor' => $this->whenOrderRelationLoaded('vendor', fn () => $this->order?->vendor ? [
                'id' => $this->order->vendor->id,
                'name' => $this->order->vendor->name,
                'slug' => $this->order->vendor->slug,
            ] : null),
            'payment_id' => $this->payment_id,
            // Embedded payment (nullable FK) so the UI can name the gateway
            // instead of echoing a bare id.
            'payment' => $this->whenLoaded('payment', fn () => $this->payment ? [
                'id' => $this->payment->id,
                'provider' => $this->payment->provider instanceof \BackedEnum
                    ? $this->payment->provider->value
                    : $this->payment->provider,
                'provider_transaction_id' => $this->payment->provider_transaction_id,
            ] : null),
            'amount' => (string) $this->amount,
            'shipping_amount' => (string) ($this->shipping_amount ?? '0.00'),
            'funding_rail' => $this->funding_rail?->value,
            'gift_card_destinations' => $this->whenLoaded('giftCardAllocations', fn () => $this->giftCardDestinations()),
            'currency_id' => $this->currency_id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'destination' => $this->destination?->value,
            'destination_label' => $this->destination?->label(),
            'reason' => $this->reason,
            'provider_refund_id' => $this->provider_refund_id,
            // BE-4: settlement evidence (read-only). The raw private-disk
            // proof path is never exposed — only the boolean.
            'settlement_reference' => $this->settlement_reference,
            'has_settlement_proof' => $this->settlement_proof_path !== null,
            'verified_non_execution_at' => $this->verified_non_execution_at,
            // Embedded currency (both endpoints eager-load it) — same shape
            // the Payment/Order admin resources use.
            'currency' => $this->whenLoaded('currency', fn () => $this->currency ? [
                'id' => $this->currency->id,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
            ] : null),
            'initiated_by' => $this->actor('initiatedBy', $this->initiated_by_type, $this->initiated_by_id),
            'settled_at' => $this->settled_at,
            'settled_by' => $this->actor('settledBy', $this->settled_by_type, $this->settled_by_id),
            'failure_reason' => $this->failure_reason,
            'withdrawn_at' => $this->withdrawn_at,
            'withdrawn_by' => $this->actor('withdrawnBy', $this->withdrawn_by_type, $this->withdrawn_by_id),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'order_item_id' => $item->order_item_id,
                'quantity' => $item->quantity,
                'amount' => (string) $item->amount,
                'tax_amount' => (string) $item->tax_amount,
                // Denormalised checkout snapshot on order_items — readable even
                // after the product itself is renamed or deleted.
                'product_id' => $item->relationLoaded('orderItem') ? $item->orderItem?->product_id : null,
                'product_name' => $item->relationLoaded('orderItem') ? $item->orderItem?->product_name : null,
                'variant_name' => $item->relationLoaded('orderItem') ? $item->orderItem?->variant_name : null,
                'sku' => $item->relationLoaded('orderItem') ? $item->orderItem?->sku : null,
            ])),
            'status_history' => $this->whenLoaded('statusHistory', fn () => $this->statusHistory->map(static fn ($entry): array => [
                'from_status' => $entry->from_status?->value,
                'to_status' => $entry->to_status?->value,
                'comment' => $entry->comment,
                'changed_by' => $entry->changed_by_id ? [
                    'type' => $entry->changed_by_type,
                    'id' => $entry->changed_by_id,
                    // The morph is unconstrained — a target model without a
                    // `name` attribute (or a dangling reference) degrades to
                    // null and the client keeps its "kind #id" fallback.
                    'name' => $entry->relationLoaded('changedBy')
                        ? self::modelName($entry->changedBy)
                        : null,
                ] : null,
                'created_at' => $entry->created_at,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * A polymorphic actor reference: always the raw morph type + id (kept for
     * back-compat), plus a display `name` when the morph target is loaded and
     * actually has one.
     */
    private function actor(string $relation, ?string $type, ?int $id): ?array
    {
        if (! $id) {
            return null;
        }

        return [
            'type' => $type,
            'id' => $id,
            'name' => $this->resource->relationLoaded($relation)
                ? self::modelName($this->resource->getRelation($relation))
                : null,
        ];
    }

    /**
     * Null-safe name read. The morph is unconstrained, so the target may be
     * missing entirely or be a model that has no `name` attribute at all.
     */
    private static function modelName(?Model $model): ?string
    {
        $name = $model?->name;

        return is_string($name) && $name !== '' ? $name : null;
    }

    /**
     * `whenLoaded()` only understands direct relations, but the invoice, buyer
     * and vendor all hang off the refund's ORDER. This keeps the key absent
     * (rather than null) unless that nested relation was genuinely loaded, so
     * "not requested" stays distinguishable from "not set".
     */
    private function whenOrderRelationLoaded(string $relation, callable $value): mixed
    {
        $loaded = $this->resource->relationLoaded('order')
            && $this->order?->relationLoaded($relation);

        return $this->when((bool) $loaded, $value);
    }
}
