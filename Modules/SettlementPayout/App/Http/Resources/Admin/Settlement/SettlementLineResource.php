<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Http\Resources\Admin\Settlement;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Read-only settlement line shared by authorized finance surfaces. Omits internal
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
                'code' => $this->currency->code,
                'symbol' => $this->currency->symbol,
            ] : null),
            'source_type' => $this->source_type,
            'source_id' => $this->source_id,
            'source_settlement_id' => $this->metadata['source_settlement_id'] ?? ($this->source_type === 'carry_forward' ? $this->source_id : null),
            'order_id' => $this->metadata['order_id'] ?? null,
            'refund_id' => $this->metadata['refund_id'] ?? null,
            'payout_id' => $this->source_type === 'payout_return' ? ($this->metadata['payout_id'] ?? null) : null,
            'source_label' => $this->source_type ? trim(preg_replace('/(?<!^)[A-Z]/', ' $0', class_basename(Relation::getMorphedModel($this->source_type) ?? $this->source_type))).($this->source_id !== null ? ' #'.$this->source_id : '') : null,
            'amount' => (string) $this->amount,
            'line_type' => $this->line_type?->value,
            'line_type_label' => $this->line_type?->label(),
            'description' => $this->description,
            'effective_at' => $this->effective_at,
            'source_effective_at' => $this->metadata['source_effective_at'] ?? null,
            'created_at' => $this->created_at,
        ];
    }
}
