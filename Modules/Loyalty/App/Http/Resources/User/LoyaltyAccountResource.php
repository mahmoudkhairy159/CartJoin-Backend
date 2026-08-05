<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Resources\User;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class LoyaltyAccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'status' => $this->status?->key(),
            'status_id' => $this->status?->value,
            'program' => [
                'public_id' => $this->loyaltyProgram?->public_id,
                'code' => $this->loyaltyProgram?->code,
            ],
            'points_balance' => (int) $this->points_balance,
            'reserved_points' => (int) $this->reserved_points,
            'available_points' => $this->availablePoints(),
            'lifetime_points_earned' => (int) $this->lifetime_points_earned,
            'qualifying_points' => (int) $this->qualifying_points,
            'tier' => $this->tier ? ['public_id' => $this->tier?->public_id] : null,
        ];
    }
}
