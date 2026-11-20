<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\OrderReturn\App\Http\Resources\ReplacementOrderResource;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;

class ReturnRequestResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'order_id' => $this->order_id,
            'user_id' => $this->user_id,
            'order_number' => $this->whenLoaded('order', fn () => $this->order?->order_number),
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'return_number' => $this->return_number,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'reason' => $this->reason,
            'notes' => $this->notes,
            'requested_refund_method' => $this->requested_refund_method?->value,
            'refund_method' => $this->refund_method?->value,
            'refund_method_label' => $this->refund_method?->label(),
            'refund_progress' => $this->refund_progress ? strtolower($this->refund_progress->name) : null,
            'reconciled_refund_id' => $this->reconciled_refund_id,
            'reconciled_refund_command_id' => $this->reconciled_refund_command_id,
            'can_exchange' => $this->hasExchangeEligibility() && (bool) auth('tenant-api')->user()?->hasPermission('returns.exchange'),
            'can_cancel' => $this->whenLoaded('statusHistory', fn () => (bool) auth('tenant-api')->user()?->hasPermission('returns.cancel')
                && app(ReturnServiceInterface::class)->canCancelBeforeReceipt($this->resource)),
            'can_restock' => $this->whenLoaded('items', fn () => $this->hasFinalReceipt() && $this->restocked_at === null
                && $this->items->contains(fn ($item) => $item->isRestockable())
                && (bool) auth('tenant-api')->user()?->hasPermission('returns.restock')),
            'receipt_complete' => $this->hasFinalReceipt(),
            'replacement_order' => ReplacementOrderResource::forReturn($this->resource),
            'approved_by_type' => $this->approved_by_type,
            'approved_by_id' => $this->approved_by_id,
            'approved_at' => $this->approved_at,
            'rejected_at' => $this->rejected_at,
            'rejection_reason' => $this->rejection_reason,
            'received_at' => $this->received_at,
            'cancelled_at' => $this->cancelled_at,
            'expired_at' => $this->expired_at,
            'expires_at' => $this->expires_at,
            'restocked_at' => $this->restocked_at,
            'refunded_at' => $this->refunded_at,
            'items' => ReturnItemResource::collection($this->whenLoaded('items')),
            'shipments' => ReturnShipmentResource::collection($this->whenLoaded('shipments')),
            'receipts' => ReturnReceiptResource::collection($this->whenLoaded('receipts')),
            'status_history' => ReturnStatusHistoryResource::collection($this->whenLoaded('statusHistory')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
