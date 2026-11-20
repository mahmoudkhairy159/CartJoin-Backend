<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources\User\OrderReturn;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\OrderReturn\App\Contracts\ReturnPickupWorkReadInterface;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Http\Resources\ReplacementOrderResource;
use Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn\ReturnShipmentResource;

/**
 * The customer's view of their own return.
 *
 * Structurally omits the internal deliberation: no `notes` (tenant-internal),
 * no `approved_by_*`, no status history, and no vendor recommendation or
 * inspection notes on the lines. `rejection_reason` IS included — a customer
 * whose request was turned down is owed the explanation.
 */
class ReturnRequestResource extends JsonResource
{
    public function toArray($request): array
    {
        $port = ReturnPickupWorkReadInterface::class;
        $pickup = $this->relationLoaded('shipments') && app()->bound($port)
            ? app($port)->publicSummary((int) $this->tenant_id, (int) $this->id)
            : null;

        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'return_number' => $this->return_number,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'reason' => $this->reason,
            'requested_refund_method' => $this->requested_refund_method?->value,
            'refund_method' => $this->refund_method?->value,
            'refund_method_label' => $this->refund_method?->label(),
            'refund_progress' => $this->refund_progress ? strtolower($this->refund_progress->name) : null,
            'replacement_order' => ReplacementOrderResource::forReturn($this->resource),
            'approved_at' => $this->approved_at,
            'rejected_at' => $this->rejected_at,
            'rejection_reason' => $this->rejection_reason,
            'received_at' => $this->received_at,
            'receipt_complete' => $this->hasFinalReceipt(),
            'cancelled_at' => $this->cancelled_at,
            'expired_at' => $this->expired_at,
            'expires_at' => $this->expires_at,
            'closure_reason' => $this->when($this->relationLoaded('shipments'), fn () => $this->closureReason()),
            'can_attach_shipment' => $this->when($this->relationLoaded('shipments'), fn () => $this->hasOpenIntake()
                && ! ($pickup['blocks_manual_attachment'] ?? false)),
            'pickup' => $this->when($this->relationLoaded('shipments'), fn () => $pickup === null
                ? null : collect($pickup)->only(['status', 'tracking_number', 'observed_at'])->all()),
            'refunded_at' => $this->refunded_at,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(static fn ($item): array => [
                'id' => $item->id,
                'order_item_id' => $item->order_item_id,
                'variant_id' => $item->variant_id,
                'product_name' => $item->relationLoaded('orderItem') ? $item->orderItem?->product_name : null,
                'quantity_requested' => $item->quantity_requested,
                'quantity_received' => $item->quantity_received,
                'condition' => $item->condition?->value,
                'condition_label' => $item->condition?->label(),
            ])),
            'shipments' => ReturnShipmentResource::collection($this->whenLoaded('shipments')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    private function closureReason(): ?string
    {
        return match ($this->status) {
            ReturnStatus::CANCELLED => $this->receipts()->where('tenant_id', $this->tenant_id)->where('finalized', 1)->exists()
                ? __('orderreturn::app.returns.closed-empty')
                : __('orderreturn::app.returns.cancelled'),
            ReturnStatus::EXPIRED => __('orderreturn::app.returns.expired'),
            default => null,
        };
    }
}
