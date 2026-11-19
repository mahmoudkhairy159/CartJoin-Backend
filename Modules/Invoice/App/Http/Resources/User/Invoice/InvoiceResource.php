<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\User\Invoice;

use Modules\Payment\App\Http\Resources\Api\Payment\PaymentResource;

class InvoiceResource extends BaseInvoiceResource
{
    public function toArray($request): array
    {
        return array_merge(parent::toArray($request), [
            'payment' => $this->whenLoaded('payments', fn () => ($latest = $this->payments->sortByDesc('id')->first()) ? new PaymentResource($latest) : null),
            'billing_snapshot' => $this->billing_snapshot,
            'issuer_snapshot' => $this->issuer_snapshot,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'id' => $item->id,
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
        ]);
    }
}
