<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Tenant\SettlementException;

use Illuminate\Http\Resources\Json\JsonResource;

final class SettlementFinanceExceptionReviewResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'actor_id' => $this->actor_id,
            'action' => $this->action->key(),
            'resulting_status' => $this->resulting_status->key(),
            'note' => $this->note,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
