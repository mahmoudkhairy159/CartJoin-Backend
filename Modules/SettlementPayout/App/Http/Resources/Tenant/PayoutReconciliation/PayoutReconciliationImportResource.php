<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant\PayoutReconciliation;

use Illuminate\Http\Resources\Json\JsonResource;

final class PayoutReconciliationImportResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'statement_reference' => $this->statement_reference,
            'requested_by_id' => $this->requested_by_id,
            'row_count' => (int) $this->row_count,
            'replayed_rows' => (int) $this->replayed_rows,
            'status' => $this->completed_at !== null ? 'completed' : ($this->failed_at === null ? 'queued' : 'failed'),
            'created_at' => $this->created_at,
            'completed_at' => $this->completed_at,
            'failed_at' => $this->failed_at,
        ];
    }
}
