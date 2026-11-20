<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant\PayoutReconciliation;

use Illuminate\Http\Resources\Json\JsonResource;

final class PayoutReturnPostingResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id, 'entry_id' => $this->entry_id, 'payout_id' => $this->payout_id,
            'currency_id' => $this->currency_id, 'amount' => $this->amount, 'effective_at' => $this->effective_at,
            'recorded_at' => $this->recorded_at, 'reviewed_by_id' => $this->reviewed_by_id, 'reason' => $this->reason,
        ];
    }
}
