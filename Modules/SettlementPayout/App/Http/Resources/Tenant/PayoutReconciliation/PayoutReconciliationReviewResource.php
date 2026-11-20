<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant\PayoutReconciliation;

use Illuminate\Http\Resources\Json\JsonResource;

final class PayoutReconciliationReviewResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'actor_id' => $this->actor_id,
            'reason' => $this->reason,
            'reviewed_at' => $this->reviewed_at,
        ];
    }
}
