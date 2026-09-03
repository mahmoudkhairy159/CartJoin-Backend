<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Resources\Tenant\CreditNote;

class CreditNoteResource extends BaseCreditNoteResource
{
    public function toArray($request): array
    {
        return array_merge(parent::toArray($request), [
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'id' => $item->id,
                'invoice_item_id' => $item->invoice_item_id,
                'refund_item_id' => $item->refund_item_id,
                'quantity' => $item->quantity,
                'amount' => (string) $item->amount,
                'tax_amount' => (string) $item->tax_amount,
            ])),
            'updated_at' => $this->updated_at,
        ]);
    }
}
