<?php

declare(strict_types=1);

namespace Modules\Wallet\App\Http\Resources\User\Wallet;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Customer ledger entry resource (T052). Exposes semantic type, positive
 * amount, direction, balance after, masked description, and times — never
 * payload hashes, internal metadata, actor private data, or risk notes.
 */
final class WalletLedgerEntryResource extends JsonResource
{
    public function toArray($request): array
    {
        $type = $this->entry_type;

        return [
            'public_id' => (string) $this->public_id,
            'entry_type' => [
                'value' => $type->value,
                'name' => $type->name,
                'label' => $type->label(),
            ],
            'direction' => $type->isCredit() ? 'credit' : 'debit',
            'amount' => (string) $this->amount,
            'balance_after' => (string) $this->balance_after,
            'description' => $this->description,
            'effective_at' => $this->effective_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
