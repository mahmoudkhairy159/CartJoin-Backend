<?php

declare(strict_types=1);

namespace Modules\Refund\App\Http\Resources\Tenant\Refund;

use Illuminate\Http\Resources\Json\JsonResource;

class RefundResource extends JsonResource
{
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
            'shipping_amount' => (string) ($this->shipping_amount ?? '0.00'),
            'wallet_ledger_public_id' => $this->wallet_ledger_public_id,
            'funding_rail' => $this->funding_rail?->value,
            'gift_card_destinations' => $this->whenLoaded('giftCardAllocations', fn () => $this->giftCardDestinations()),
            'currency_id' => $this->currency_id,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'destination' => $this->destination?->value,
            'destination_label' => $this->destination?->label(),
            'reason' => $this->reason,
            'provider_refund_id' => $this->provider_refund_id,
            // BE-4: settlement evidence (read-only). The raw private-disk
            // proof path is never exposed — only the boolean.
            'settlement_reference' => $this->settlement_reference,
            'has_settlement_proof' => $this->settlement_proof_path !== null,
            'verified_non_execution_at' => $this->verified_non_execution_at,
            'initiated_by' => $this->initiated_by_id ? [
                'type' => $this->initiated_by_type,
                'id' => $this->initiated_by_id,
            ] : null,
            'settled_at' => $this->settled_at,
            'settled_by' => $this->settled_by_id ? [
                'type' => $this->settled_by_type,
                'id' => $this->settled_by_id,
            ] : null,
            'failure_reason' => $this->failure_reason,
            'withdrawn_at' => $this->withdrawn_at,
            'withdrawn_by' => $this->withdrawn_by_id ? [
                'type' => $this->withdrawn_by_type,
                'id' => $this->withdrawn_by_id,
            ] : null,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'order_item_id' => $item->order_item_id,
                'product_id' => $item->relationLoaded('orderItem') ? $item->orderItem?->product_id : null,
                'product_name' => $item->relationLoaded('orderItem') ? $item->orderItem?->product_name : null,
                'sku' => $item->relationLoaded('orderItem') ? $item->orderItem?->sku : null,
                'quantity' => $item->quantity,
                'amount' => (string) $item->amount,
                'tax_amount' => (string) $item->tax_amount,
            ])),
            'status_history' => $this->whenLoaded('statusHistory', fn () => $this->statusHistory->map(static fn ($entry): array => [
                'from_status' => $entry->from_status?->value,
                'to_status' => $entry->to_status?->value,
                'comment' => $entry->comment,
                'changed_by' => $entry->changed_by_id ? [
                    'type' => $entry->changed_by_type,
                    'id' => $entry->changed_by_id,
                ] : null,
                'created_at' => $entry->created_at,
            ])),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
