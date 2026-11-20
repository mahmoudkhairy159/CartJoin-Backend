<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant\Payout;

use Illuminate\Http\Resources\Json\JsonResource;

class PayoutResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'vendor_id' => $this->vendor_id,
            'vendor_name' => $this->whenLoaded('vendor', fn () => $this->vendor?->name),
            // Selected column from PayoutRepository's tenant-scoped subquery,
            // not a relation — so no whenLoaded(). Null when this tenant has
            // no `tenant_vendors` row for the vendor (possible on historical
            // rows); the dashboard degrades to plain text.
            'tenant_vendor_id' => $this->tenant_vendor_id,
            'settlement_id' => $this->settlement_id,
            'replaces_payout_id' => $this->replaces_payout_id,
            'replacement_payout_id' => $this->replacement_payout_id === null ? null : (int) $this->replacement_payout_id,
            'available_at' => $this->available_at,
            'settlement_number' => $this->whenLoaded('settlement', fn () => $this->settlement?->settlement_number),
            'payout_number' => $this->payout_number,
            'vendor_payout_account_id' => $this->vendor_payout_account_id,
            'currency_id' => $this->currency_id,
            'can_process' => $this->whenHas('can_process'),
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
            'processing_actor_id' => $this->processing_actor_id,
            'evidence_verified_by_id' => $this->evidence_verified_by_id,
            'can_match_destination_evidence' => $this->destination_fingerprint !== null,
            'requires_outcome_evidence' => $this->resource->requiresOutcomeEvidence(),
            'destination_review_required' => (bool) $this->destination_review_required
                || ($this->destination_verification_version === null && ! $this->status?->isTerminal()),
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
