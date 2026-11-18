<?php

declare(strict_types=1);

namespace Modules\Cart\App\Http\Resources\Tenant;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Cart\App\Enums\CartRecoveryReason;
use Modules\Cart\App\Enums\CartRecoveryStatus;

final class CartRecoveryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'cart_reference' => $this->cart_id, 'status' => CartRecoveryStatus::from((int) $this->status)->label(),
            'reason' => $this->reason_code ? CartRecoveryReason::from((int) $this->reason_code)->label() : null,
            'channel' => (int) $this->channel === 2 ? 'sms' : 'email', 'attempts' => $this->attempts, 'maximum_attempts' => 3,
            'source_is_test' => $this->source_is_test, 'action_at' => $this->action_at?->toIso8601String(),
            'available_at' => $this->available_at?->toIso8601String(), 'deadline_at' => $this->deadline_at?->toIso8601String(),
            'accepted_test_at' => $this->accepted_test_at?->toIso8601String(),
            'can_retry' => (int) $this->status === 6 && (int) $this->attempts < 3 && $this->deadline_at->isFuture()];
    }
}
