<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Resources\User;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class GiftCardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['public_id' => $this->public_id, 'type' => $this->card_type?->key() ?? $this->card_type, 'type_id' => $this->card_type?->value ?? $this->card_type, 'masked_code' => $this->masked_code, 'initial_balance' => $this->initial_balance, 'current_balance' => $this->current_balance, 'currency_id' => $this->currency_id, 'currency' => $this->whenLoaded('currency', fn () => $this->currency?->code), 'status' => $this->lifecycle_status?->key() ?? $this->lifecycle_status, 'status_id' => $this->lifecycle_status?->value ?? $this->lifecycle_status, 'expires_at' => $this->expires_at?->toIso8601String(), 'transactions' => $this->whenLoaded('transactions', fn () => GiftCardTransactionResource::collection($this->transactions))];
    }
}
