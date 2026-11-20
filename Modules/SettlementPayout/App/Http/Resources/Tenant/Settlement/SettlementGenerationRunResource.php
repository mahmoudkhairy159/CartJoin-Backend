<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant\Settlement;

use Illuminate\Http\Resources\Json\JsonResource;

final class SettlementGenerationRunResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->wireName(),
            'vendor_id' => $this->vendor_id,
            'currency_id' => $this->currency_id,
            'from' => $this->period_start,
            'to' => $this->period_end,
            'settlement_id' => $this->settlement_id,
            'reason' => $this->reason,
            'blocking_source' => $this->blocking_source,
            'requested_by_id' => $this->requested_by_id,
            'updated_at' => $this->updated_at,
            'finished_at' => $this->finished_at,
        ];
    }
}
