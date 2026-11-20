<?php

declare(strict_types=1);

namespace Modules\Shipping\App\Http\Resources\Shared;

use Modules\Shipping\App\Models\ShipmentDeliveryException;

final class ShipmentDeliveryExceptionResource
{
    public static function forRead(?ShipmentDeliveryException $exception, bool $includeOperationalDetails = false): ?array
    {
        if ($exception === null || $exception->cleared_at !== null) {
            return null;
        }

        $public = [
            'id' => (int) $exception->id,
            'state' => $exception->state->code(),
            'attempt_count' => (int) $exception->attempt_count,
            'occurred_at' => $exception->occurred_at->toIso8601String(),
            'next_attempt_at' => $exception->next_attempt_at?->toIso8601String(),
        ];
        if (! $includeOperationalDetails) {
            return $exception->state->code() === 'tracking_conflict' ? null : $public;
        }

        return [...$public,
            'carrier_state' => $exception->carrier_state === null ? null : (int) $exception->carrier_state,
            'reason_code' => $exception->reason_code === null ? null : (int) $exception->reason_code,
            'reason' => $exception->reason,
            'acknowledged_at' => $exception->acknowledged_at?->toIso8601String(),
            'acknowledgment_reason' => $exception->acknowledgment_reason,
            'assigned_to_id' => $exception->assigned_to_id === null ? null : (int) $exception->assigned_to_id,
            'review_due_at' => $exception->review_due_at?->toIso8601String(),
            'resolved_at' => $exception->resolved_at?->toIso8601String(),
        ];
    }
}
