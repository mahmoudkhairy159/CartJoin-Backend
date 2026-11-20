<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant\PayoutReconciliation;

use Illuminate\Http\Resources\Json\JsonResource;

final class PayoutReconciliationEntryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'import_id' => $this->import_id,
            'line_reference' => $this->line_reference,
            'transfer_reference' => $this->transfer_reference,
            'original_transfer_reference' => $this->original_transfer_reference,
            'payout_number' => $this->payout_number,
            'candidate_payout_id' => $this->candidate_payout_id,
            'type' => $this->entry_type->key(),
            'entry_type' => $this->entry_type->value,
            'status' => $this->status->value,
            'status_key' => $this->status->key(),
            'status_label' => $this->status->label(),
            'currency_code' => $this->currency_code,
            'amount' => (string) $this->amount,
            'occurred_at' => $this->occurred_at,
            'recorded_at' => $this->created_at,
            'classified_at' => $this->classified_at,
            'classification_version' => $this->classification_key,
            'findings' => $this->findings ?? [],
            'acknowledged_at' => $this->acknowledged_at,
        ];
    }
}
