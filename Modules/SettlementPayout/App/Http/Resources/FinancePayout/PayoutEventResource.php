<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\FinancePayout;

use Illuminate\Http\Resources\Json\JsonResource;

final class PayoutEventResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'event_type' => $this->event_type?->value,
            'event_type_label' => $this->event_type?->label(),
            'occurred_at' => $this->occurred_at,
            'recorded_at' => $this->created_at,
            'actor_id' => $this->payload['actor_id'] ?? null,
            'reason' => $this->payload['reason'] ?? $this->payload['failure_reason'] ?? null,
        ];
    }
}
