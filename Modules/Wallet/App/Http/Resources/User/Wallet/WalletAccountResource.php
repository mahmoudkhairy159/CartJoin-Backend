<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Resources\User\Wallet;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Customer Wallet account resource (T052). Exposes posted/held/available,
 * currency, state, and last activity — never risk notes.
 */
final class WalletAccountResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'public_id' => (string) $this->public_id,
            'currency' => $this->whenLoaded('currency', fn () => [
                'id' => (int) $this->currency->id,
                'code' => (string) $this->currency->code,
            ]),
            'posted_balance' => (string) $this->balance,
            'held_balance' => (string) $this->held_balance,
            'available_balance' => bcsub((string) $this->balance, (string) $this->held_balance, 2),
            'status' => [
                'value' => $this->status->value,
                'name' => $this->status->name,
                'label' => $this->status->label(),
            ],
            'last_activity_at' => $this->last_activity_at?->toIso8601String(),
        ];
    }
}
