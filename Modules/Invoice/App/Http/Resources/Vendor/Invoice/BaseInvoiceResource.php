<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\Vendor\Invoice;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vendor-redacted resource — omits `billing_snapshot.email`/`phone` and any
 * other buyer PII; buyer name + shipping-region-level address only
 * (REQ-078-013). Structural omission, not conditional redaction: fields that
 * a vendor should never see are simply never selected out of the snapshot.
 */
class BaseInvoiceResource extends JsonResource
{
    public function toArray($request): array
    {
        $billing = (array) ($this->billing_snapshot ?? []);

        return [
            'id' => $this->id,
            'invoice_number' => $this->invoice_number,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'issued_at' => $this->issued_at,
            'due_at' => $this->due_at,
            'paid_at' => $this->paid_at,
            // 079-multi-vendor-checkout: an umbrella invoice has 1..N child
            // orders, one per vendor. `orders` is eager-loaded constrained to
            // this vendor (InvoiceRepository::vendorScopedRelations), so the
            // first — and only — row is this vendor's own order.
            'order_id' => $this->whenLoaded('orders', fn () => $this->orders->first()?->id),
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency ? [
                'id' => $this->currency->id,
                'name' => $this->currency->name,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
            ] : null),
            // THE VENDOR'S OWN SHARE: bcmath sum of this vendor's lines only.
            // `items` arrives pre-constrained to vendor_id, so this is never
            // another vendor's money (REQ-078-013).
            'vendor_line_subtotal' => $this->whenLoaded('items', fn (): string => $this->items->reduce(
                static fn (string $carry, $item): string => bcadd($carry, (string) $item->line_total, 2),
                '0.00',
            )),
            // THE WHOLE INVOICE, ALL VENDORS. Deliberately named so it can
            // never be mistaken for the vendor's share above.
            'invoice_grand_total' => (string) $this->grand_total,
            'buyer' => [
                'name' => $billing['name'] ?? null,
                'address_line_1' => $billing['address_line_1'] ?? null,
                'address_line_2' => $billing['address_line_2'] ?? null,
                'city' => $billing['city'] ?? null,
                'state' => $billing['state'] ?? null,
                'country' => $billing['country'] ?? null,
                'postal_code' => $billing['postal_code'] ?? null,
            ],
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                // Stable key for the client — invoice lines were being
                // tracked positionally for want of one.
                'id' => $item->id,
                'sku' => $item->sku,
                'name' => $item->name,
                'quantity' => $item->quantity,
                'unit_price' => (string) $item->unit_price,
                'line_total' => (string) $item->line_total,
            ])),
        ];
    }
}
