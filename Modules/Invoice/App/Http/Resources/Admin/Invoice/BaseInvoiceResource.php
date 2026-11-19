<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\Admin\Invoice;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseInvoiceResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'invoice_number' => $this->invoice_number,
            'series' => $this->series,
            'invoiceable_type' => $this->invoiceable_type,
            'invoiceable_id' => $this->invoiceable_id,
            'user_id' => $this->user_id,
            // Display-only references — emitted only when the serving
            // controller eager-loaded `user`/`currency` (the admin list does).
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'currency_id' => $this->currency_id,
            'currency_code' => $this->whenLoaded('currency', fn () => $this->currency?->code),
            'subtotal' => (string) $this->subtotal,
            'discount_total' => (string) $this->discount_total,
            'tax_total' => (string) $this->tax_total,
            'shipping_total' => (string) $this->shipping_total,
            'grand_total' => (string) $this->grand_total,
            'tax_rate' => (string) $this->tax_rate,
            'status' => $this->status?->value,
            'document_status' => $this->resource->documentStatus()?->value,
            'status_label' => $this->status?->label(),
            'issued_at' => $this->issued_at,
            'due_at' => $this->due_at,
            'paid_at' => $this->paid_at,
            'pdf_ready' => ! empty($this->pdf_path),
            'created_at' => $this->created_at,
        ];
    }
}
