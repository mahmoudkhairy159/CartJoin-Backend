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
            // A plain string column (not enum-cast on the model) — same as the
            // admin base resource; values are InvoiceSeries's `standard` /
            // `credit_note` / `proforma`.
            'series' => $this->series,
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
            // WHOLE-INVOICE HEADER FIGURES (all vendors' lines on the umbrella
            // invoice) — the same plain columns the admin resource emits, so
            // the UI can show the invoice-level build-up next to the vendor's
            // own share. Named fields below carry the distinction; these keep
            // the admin names verbatim.
            'subtotal' => (string) $this->subtotal,
            'discount_total' => (string) $this->discount_total,
            'tax_total' => (string) $this->tax_total,
            'shipping_total' => (string) $this->shipping_total,
            'tax_rate' => (string) $this->tax_rate,
            // Informational only — there is no vendor PDF route; the UI may
            // badge it, never link it (mirrors the admin resource).
            'pdf_ready' => ! empty($this->pdf_path),
            // THE VENDOR'S OWN SHARE: bcmath sums over this vendor's lines
            // only. `items` arrives pre-constrained to vendor_id, so these
            // are never another vendor's money (REQ-078-013). The build-up
            // mirrors the admin paper-invoice rows: gross subtotal → line
            // discounts → tax, landing on `vendor_line_subtotal`.
            'vendor_subtotal' => $this->whenLoaded('items', fn (): string => $this->items->reduce(
                static fn (string $carry, $item): string => bcadd($carry, (string) $item->line_subtotal, 2),
                '0.00',
            )),
            'vendor_discount_total' => $this->whenLoaded('items', fn (): string => $this->items->reduce(
                static fn (string $carry, $item): string => bcadd($carry, (string) $item->discount_amount, 2),
                '0.00',
            )),
            'vendor_coupon_discount' => $this->whenLoaded('orders', fn () => $this->orders->first()?->coupon_discount),
            'vendor_coupon_shipping_discount' => $this->whenLoaded('orders', fn () => $this->orders->first()?->coupon_shipping_discount),
            'vendor_tenant_coupon_funding' => $this->whenLoaded('items', fn (): string => $this->items->reduce(
                static fn (string $carry, $item): string => bcadd($carry, (string) ($item->tenant_coupon_funding ?? '0.00'), 2),
                '0.00',
            )),
            'vendor_tax_total' => $this->whenLoaded('items', fn (): string => $this->items->reduce(
                static fn (string $carry, $item): string => bcadd($carry, (string) $item->tax_amount, 2),
                '0.00',
            )),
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
