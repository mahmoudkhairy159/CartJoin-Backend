<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Admin\Payout;

use Illuminate\Http\Resources\Json\JsonResource;

class PayoutResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'vendor_id' => $this->vendor_id,
            // Readable vendor reference — absent unless the controller
            // eager-loaded the (translatable) vendor relation.
            'vendor_name' => $this->whenLoaded('vendor', fn () => $this->vendor?->name),
            'settlement_id' => $this->settlement_id,
            'replaces_payout_id' => $this->replaces_payout_id,
            'available_at' => $this->available_at,
            // Readable settlement reference for the reconciliation screens.
            'settlement_number' => $this->whenLoaded(
                'settlement',
                fn () => $this->settlement?->settlement_number,
            ),
            'payout_number' => $this->payout_number,
            'vendor_payout_account_id' => $this->vendor_payout_account_id,
            'currency_id' => $this->currency_id,
            // Display-only — emitted only when the serving controller
            // eager-loaded `currency` (the admin surface does).
            'currency_code' => $this->whenLoaded('currency', fn () => $this->currency?->code),
            // Destination snapshot is masked and immutable — never raw credentials.
            'destination_snapshot' => $this->destination_snapshot,
            'amount' => (string) $this->amount,
            'provider' => $this->provider,
            'transfer_reference' => $this->transfer_reference,
            'proof_reference' => $this->proof_reference,
            'note' => $this->note,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'hold_origin' => $this->resource->holdOriginLabel(),
            'evidence_outcome' => $this->evidence_outcome?->key(),
            'evidence_verified_at' => $this->evidence_verified_at,
            'action_replayed' => (bool) $this->action_replayed,
            'failure_code' => $this->failure_code,
            'failure_reason' => $this->failure_reason,
            'hold_reason' => $this->hold_reason,
            'processing_at' => $this->processing_at,
            'transferred_at' => $this->transferred_at,
            'paid_at' => $this->paid_at,
            'held_at' => $this->held_at,
            'failed_at' => $this->failed_at,
            'cancelled_at' => $this->cancelled_at,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
