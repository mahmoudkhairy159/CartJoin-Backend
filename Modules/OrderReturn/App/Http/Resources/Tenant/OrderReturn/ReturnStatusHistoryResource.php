<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the append-only transition audit. Exposed on the Tenant and
 * Admin surfaces only — the customer and vendor surfaces see the current
 * status, not the internal deliberation behind it.
 */
class ReturnStatusHistoryResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'from_status' => $this->from_status?->value,
            'from_status_label' => $this->from_status?->label(),
            'to_status' => $this->to_status?->value,
            'to_status_label' => $this->to_status?->label(),
            'comment' => $this->comment,
            'changed_by_type' => $this->changed_by_type,
            'changed_by_id' => $this->changed_by_id,
            'created_at' => $this->created_at,
        ];
    }
}
