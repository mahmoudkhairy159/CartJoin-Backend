<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\Vendor\Invoice;

use Modules\Payment\App\Http\Resources\Vendor\Payment\PaymentResource;

/**
 * Vendor invoice detail. Mirrors User\Invoice\InvoiceResource's shape, with
 * deliberate differences:
 *
 *  - `billing_snapshot` is NOT merged back in. The vendor base resource omits
 *    buyer PII structurally (REQ-078-013); echoing the raw snapshot on the
 *    detail route would undo exactly that. `issuer_snapshot` is the tenant's
 *    own issuing entity, not buyer data, so it stays.
 *  - `items` and `orders` are whatever InvoiceRepository::findForVendor eager
 *    loaded — i.e. already constrained to this vendor. Callers must never
 *    `->load(['items','orders'])` on the way in, which would refetch them
 *    unscoped and leak another vendor's lines.
 *  - `payments` are the umbrella invoice's money trail (`payments.invoice_id`
 *    — checkout payments charge the invoice, not a single order). Like
 *    `currency`, they are invoice-level reference data, not vendor-scoped
 *    rows; the vendor PaymentResource redacts gateway identifiers.
 */
class InvoiceResource extends BaseInvoiceResource
{
    public function toArray($request): array
    {
        return array_merge(parent::toArray($request), [
            'issuer_snapshot' => $this->issuer_snapshot,
            'payments' => $this->whenLoaded('payments', fn () => PaymentResource::collection($this->payments)),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'id' => $item->id,
                'order_item_id' => $item->order_item_id,
                'product_id' => $item->product_id,
                'sku' => $item->sku,
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unit_price' => (string) $item->unit_price,
                'line_subtotal' => (string) $item->line_subtotal,
                'discount_amount' => (string) $item->discount_amount,
                'coupon_discount' => $item->coupon_discount,
                'tenant_coupon_funding' => $item->tenant_coupon_funding,
                'tax_amount' => (string) $item->tax_amount,
                'line_total' => (string) $item->line_total,
                'tax_rate' => (string) $item->tax_rate,
            ])),
            // This vendor's own child order only (1 row), not the umbrella
            // invoice's full per-vendor breakdown.
            'orders' => $this->whenLoaded('orders', fn () => $this->orders->map(static fn ($order): array => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'status' => $order->status?->value,
                'status_label' => $order->status?->label(),
                'shipping_status' => $order->shipping_status?->value,
                'subtotal' => (string) $order->subtotal,
                'tax_total' => (string) $order->tax_total,
                'shipping_total' => (string) $order->shipping_total,
                'grand_total' => (string) $order->grand_total,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ]);
    }
}
