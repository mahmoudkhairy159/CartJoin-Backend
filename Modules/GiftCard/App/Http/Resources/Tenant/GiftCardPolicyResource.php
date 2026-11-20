<?php

declare(strict_types=1);

namespace Modules\GiftCard\App\Http\Resources\Tenant;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Exposes policy settings only — the created_by/updated_by actor columns stay
 * internal and are never part of the tenant-facing contract.
 */
final class GiftCardPolicyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'card_type' => $this->card_type?->key() ?? $this->card_type,
            'card_type_id' => $this->card_type?->value ?? $this->card_type,
            'denominations' => $this->denominations ?? [],
            'minimum_amount' => $this->minimum_amount,
            'maximum_amount' => $this->maximum_amount,
            'approval_threshold' => $this->approval_threshold,
            'expiry_days' => $this->expiry_days,
            'purchase_refundable' => (bool) $this->purchase_refundable,
            'stacking_enabled' => (bool) $this->stacking_enabled,
            'maximum_cards_per_order' => (int) $this->maximum_cards_per_order,
            'reservation_ttl_minutes' => (int) $this->reservation_ttl_minutes,
            'notify_on_issue' => (bool) $this->notify_on_issue,
            'notify_on_redemption' => (bool) $this->notify_on_redemption,
            'notify_before_expiry' => (bool) $this->notify_before_expiry,
            'status' => $this->status?->key() ?? $this->status,
            'status_id' => $this->status?->value ?? $this->status,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
