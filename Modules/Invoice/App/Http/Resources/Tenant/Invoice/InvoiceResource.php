<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\Tenant\Invoice;

class InvoiceResource extends BaseInvoiceResource
{
    public function toArray($request): array
    {
        return array_merge(parent::toArray($request), [
            'billing_snapshot' => $this->billing_snapshot,
            'issuer_snapshot' => $this->issuer_snapshot,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'id' => $item->id,
                'order_item_id' => $item->order_item_id,
                'product_id' => $item->product_id,
                'vendor_id' => $item->vendor_id,
                'sku' => $item->sku,
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unit_price' => (string) $item->unit_price,
                'line_subtotal' => (string) $item->line_subtotal,
                'discount_amount' => (string) $item->discount_amount,
                'tax_amount' => (string) $item->tax_amount,
                'line_total' => (string) $item->line_total,
                'tax_rate' => (string) $item->tax_rate,
            ])),
            // 079-multi-vendor-checkout: the per-vendor order breakdown —
            // 1..N orders per invoice (N=1 for a single-vendor cart).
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
            'updated_at' => $this->updated_at,
        ]);
    }
}
