<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin \Modules\SettlementPayout\App\Models\SettlementPaymentEvidence */
final class SettlementPaymentEvidenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id, 'order_id' => (int) $this->order_id, 'payment_id' => (int) $this->payment_id,
            'currency_id' => (int) $this->currency_id, 'vendor_id' => (int) $this->vendor_id,
            'currency_code' => $this->currency?->code,
            'refund_id' => $this->refund_id, 'reverses_id' => $this->reverses_id, 'kind' => $this->kind->value,
            'kind_label' => $this->kind->label(), 'reference' => $this->reference, 'case_reference' => $this->case_reference,
            'provider_transaction_reference' => $this->provider_transaction_reference,
            'movement_reference' => $this->movement_reference, 'movement_amount' => $this->movement_amount,
            'seller_principal' => $this->seller_principal,
            'evidence_sha256' => $this->evidence_sha256, 'amount' => $this->amount, 'seller_effect' => $this->seller_effect,
            'approved' => $this->approved, 'effective_at' => $this->effective_at->toIso8601String(),
            'ledger_effective_at' => $this->ledger_effective_at->toIso8601String(),
            'submitted_at' => $this->submitted_at->toIso8601String(), 'submitted_by_id' => (int) $this->submitted_by_id,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(), 'reviewed_by_id' => $this->reviewed_by_id,
            'review_note' => $this->review_note, 'posted_at' => $this->posted_at?->toIso8601String(),
            'can_review' => $this->reviewed_at === null && (int) $this->submitted_by_id !== (int) $request->user('tenant-api')->getAuthIdentifier(),
        ];
    }
}
