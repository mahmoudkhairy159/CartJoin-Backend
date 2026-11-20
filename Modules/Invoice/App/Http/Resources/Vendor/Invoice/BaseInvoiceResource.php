<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\Vendor\Invoice;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Vendor-redacted resource (BE-2 item 8) — omits `billing_snapshot.email`/
 * `phone` and any other buyer PII; buyer name + shipping-region-level
 * address only (REQ-078-013). Structural omission, not conditional
 * redaction: fields that a vendor should never see are simply never
 * selected out of the snapshot.
 *
 * WHOLE-INVOICE figures are gone: the vendor sees only its own lines and
 * `vendor_totals` (computed from those lines plus its own child order's
 * shipping) — never another vendor's share, the umbrella invoice's totals,
 * or any payment amounts. Payments are a buyer/tenant concern; the vendor
 * settlement basis is its own order + its own lines.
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
            // Null while the invoice is still a numberless DRAFT.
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
            'pdf_ready' => ! empty($this->pdf_path),
            // THE VENDOR'S OWN SHARE (BE-2 item 8): bcmath sums over this
            // vendor's lines only, plus the vendor's own order's shipping.
            // `items` and `orders` arrive pre-constrained to vendor_id, so
            // these are never another vendor's money (REQ-078-013). The
            // build-up mirrors the paper-invoice rows: gross subtotal → line
            // discounts → tax + shipping → grand total.
            'vendor_totals' => $this->whenLoaded('items', function (): array {
                $subtotal = $this->items->reduce(
                    static fn (string $carry, $item): string => bcadd($carry, (string) $item->line_subtotal, 2),
                    '0.00',
                );
                $discountTotal = $this->items->reduce(
                    static fn (string $carry, $item): string => bcadd($carry, (string) $item->discount_amount, 2),
                    '0.00',
                );
                $taxTotal = $this->items->reduce(
                    static fn (string $carry, $item): string => bcadd($carry, (string) $item->tax_amount, 2),
                    '0.00',
                );
                $lineSubtotal = $this->items->reduce(
                    static fn (string $carry, $item): string => bcadd($carry, (string) $item->line_total, 2),
                    '0.00',
                );
                $shippingTotal = (string) ($this->orders->first()?->shipping_total ?? '0.00');

                return [
                    'subtotal' => $subtotal,
                    'discount_total' => $discountTotal,
                    'tax_total' => $taxTotal,
                    'shipping_total' => $shippingTotal,
                    'grand_total' => bcadd($lineSubtotal, $shippingTotal, 2),
                ];
            }),
            'vendor_coupon_discount' => $this->whenLoaded('orders', fn () => $this->orders->first()?->coupon_discount),
            'vendor_coupon_shipping_discount' => $this->whenLoaded('orders', fn () => $this->orders->first()?->coupon_shipping_discount),
            'vendor_tenant_coupon_funding' => $this->whenLoaded('items', fn (): string => $this->items->reduce(
                static fn (string $carry, $item): string => bcadd($carry, (string) ($item->tenant_coupon_funding ?? '0.00'), 2),
                '0.00',
            )),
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
