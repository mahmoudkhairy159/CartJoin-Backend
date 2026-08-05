<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Resources\User;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class GiftCardTransactionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['type' => $this->entry_type?->key() ?? $this->entry_type, 'type_id' => $this->entry_type?->value ?? $this->entry_type, 'amount' => $this->amount, 'balance_after' => $this->balance_after, 'effective_at' => $this->effective_at?->toIso8601String()];
    }
}
