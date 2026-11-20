<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Resources\User\Refund;

use Illuminate\Http\Resources\Json\JsonResource;

class RefundResource extends JsonResource
{
    /**
     * Customer-facing resource. `provider_refund_id` and `failure_reason` are
     * structurally omitted for the same reason the vendor surface omits them:
     * they are raw gateway/dispute internals, and the buyer is the lowest-trust
     * actor of the four surfaces. `reason` (the tenant-authored refund reason)
     * is kept — that one is written for the customer.
     */
    public function toArray($request): array
    {
        $relations = $this->resource->getRelations();
        $order = $relations['order'] ?? null;
        $invoice = $order?->getRelations()['invoice'] ?? null;
        $creditNote = $relations['creditNote'] ?? null;
        $command = $relations['command'] ?? null;
        $predecessor = $relations['predecessor'] ?? null;
        $replacement = $relations['replacement'] ?? null;
        $hasLinkedNote = $invoice !== null && $creditNote !== null && (int) $creditNote->invoice_id === (int) $invoice->id;
        $sourceType = $command !== null && (int) $command->order_id === (int) $this->order_id
            && in_array($command->source_type, ['return', 'order_cancellation', 'order_quantity_reduction'], true)
            ? $command->source_type : null;

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'order_id' => $this->order_id,
            'payment_id' => $this->payment_id,
            'order_number' => $order?->order_number,
            'invoice_id' => $invoice?->id,
            'invoice_number' => $invoice?->invoice_number,
            'credit_note_id' => $hasLinkedNote ? $creditNote->id : null,
            'credit_note_number' => $hasLinkedNote ? $creditNote->credit_note_number : null,
            'retry_of_refund_id' => (int) $predecessor?->order_id === (int) $this->order_id ? $predecessor->id : null,
            'replacement_refund_id' => (int) $replacement?->order_id === (int) $this->order_id ? $replacement->id : null,
            'source_type' => $sourceType,
            'amount' => (string) $this->amount,
            'shipping_amount' => (string) ($this->shipping_amount ?? '0.00'),
            'currency_id' => $this->currency_id,
            'currency' => ($relations['currency'] ?? null)?->code,
            'wallet_ledger_public_id' => $this->wallet_ledger_public_id,
            'funding_rail' => $this->funding_rail?->value,
            'gift_card_destinations' => $this->whenLoaded('giftCardAllocations', fn () => $this->giftCardDestinations()),
            'destination' => $this->destination?->value,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'reason' => $this->reason,
            'settled_at' => $this->settled_at,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'order_item_id' => $item->order_item_id,
                'quantity' => $item->quantity,
                'amount' => (string) $item->amount,
                'tax_amount' => (string) $item->tax_amount,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
