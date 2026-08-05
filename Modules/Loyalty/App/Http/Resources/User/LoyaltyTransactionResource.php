<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Resources\User;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class LoyaltyTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'type' => $this->type?->key(),
            'type_id' => $this->type?->value,
            'points' => (int) $this->points,
            'balance_after' => (int) $this->balance_after,
            'effective_at' => $this->effective_at?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
        ];
    }
}
