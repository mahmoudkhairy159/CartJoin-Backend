<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Resources\Vendor\Refund;

use Illuminate\Http\Resources\Json\JsonResource;

class RefundResource extends JsonResource
{
    /**
     * Vendor-redacted resource — omits internal settlement/gateway detail
     * (reason, failure_reason, provider_refund_id) that vendors don't need
     * to see and that could leak dispute/gateway internals beyond their
     * own scope. This is a structural omission, not conditional redaction.
     *
     * `items` is loaded vendor-scoped by RefundService::findForVendor(), so
     * `vendor_amount` — the part of this refund that touches THIS vendor — is
     * the number a vendor should reconcile against. `amount` is the whole
     * header, which on a multi-vendor order also covers other vendors' lines.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'order_id' => $this->order_id,
            'payment_id' => $this->payment_id,
            'order_number' => $this->whenLoaded('order', fn () => $this->order?->order_number),
            'payment_reference' => $this->whenLoaded('payment', fn () => $this->payment?->provider_transaction_id),
            'amount' => (string) $this->amount,
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency ? [
                'id' => $this->currency->id,
                'name' => $this->currency->name,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
            ] : null),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'settled_at' => $this->settled_at,
            // BE-4: settlement evidence (read-only). The raw private-disk
            // proof path is never exposed — only the boolean.
            'settlement_reference' => $this->settlement_reference,
            'has_settlement_proof' => $this->settlement_proof_path !== null,
            'verified_non_execution_at' => $this->verified_non_execution_at,
            'vendor_amount' => $this->whenLoaded('items', fn (): string => $this->items->reduce(
                static fn (string $carry, $item): string => bcadd(
                    $carry,
                    bcadd((string) $item->amount, (string) $item->tax_amount, 2),
                    2,
                ),
                '0.00',
            )),
            // The product snapshot columns live on `order_items` and are
            // immutable, so a renamed or deleted product still shows what was
            // actually refunded. Mirrors the Tenant sibling
            // `Tenant/OrderReturn/ReturnItemResource.php:23-26`.
            //
            // `relationLoaded()` rather than `whenLoaded()` because these are
            // raw models mapped inside a closure, not a nested resource — the
            // eager-load is `items.orderItem` in
            // `RefundRepository::vendorItemsRelation()`.
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'order_item_id' => $item->order_item_id,
                'product_id' => $item->relationLoaded('orderItem') ? $item->orderItem?->product_id : null,
                'product_name' => $item->relationLoaded('orderItem') ? $item->orderItem?->product_name : null,
                'variant_name' => $item->relationLoaded('orderItem') ? $item->orderItem?->variant_name : null,
                'sku' => $item->relationLoaded('orderItem') ? $item->orderItem?->sku : null,
                'quantity' => $item->quantity,
                'amount' => (string) $item->amount,
                'tax_amount' => (string) $item->tax_amount,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
