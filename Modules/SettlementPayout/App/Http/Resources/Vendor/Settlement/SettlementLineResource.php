<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Vendor\Settlement;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Read-only vendor view of a settlement line. Omits internal
 * reconciliation/idempotency context (source_event_key, metadata).
 */
class SettlementLineResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'settlement_id' => $this->settlement_id,
            'currency_id' => $this->currency_id,
            'currency' => $this->whenLoaded('currency', fn () => $this->currency ? [
                'id' => $this->currency->id,
                'name' => $this->currency->name,
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
            ] : null),
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'payout_id' => $this->source_type === 'payout_return' ? ($this->metadata['payout_id'] ?? null) : null,
            'amount' => (string) $this->amount,
            'line_type' => $this->line_type?->value,
            'line_type_label' => $this->line_type?->label(),
            'description' => $this->description,
            'effective_at' => $this->effective_at,
        ];
    }
}
