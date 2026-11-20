<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Resources\Tenant;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class GiftCardStaffApprovalResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'card_public_id' => $this->whenLoaded('giftCard', fn (): ?string => $this->giftCard?->public_id),
            'action' => $this->action->key(),
            'action_id' => $this->action->value,
            'status_id' => $this->status->value,
            'status' => $this->status->key(),
            'amount' => (string) $this->amount,
            'currency_id' => $this->currency_id,
            'reason' => $this->reason,
            'review_reason' => $this->review_reason,
            'requested_by_id' => $this->requested_by_id,
            'reviewed_by_id' => $this->reviewed_by_id,
            'reviewed_at' => $this->reviewed_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
