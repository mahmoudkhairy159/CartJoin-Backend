<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Resources\Tenant\Order;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class OrderQuantityReductionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'order_id' => (int) $this->order_id,
            'revision' => $this->revision,
            'state' => $this->status->wire(),
            'can_abandon' => (bool) ($this->can_abandon ?? false),
            'reason' => $this->reason,
            'amount' => $this->amount,
            'lines' => $this->lines,
            'created_at' => $this->created_at?->toIso8601String(),
            'settled_at' => $this->settled_at?->toIso8601String(),
            'abandoned_revision' => $this->abandoned_revision,
            'abandoned_reason' => $this->abandoned_reason,
            'abandoned_at' => $this->abandoned_at?->toIso8601String(),
        ];
    }
}
