<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Resources\Admin\OrderReturn;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn\ReturnItemResource;
use Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn\ReturnShipmentResource;
use Modules\OrderReturn\App\Http\Resources\Tenant\OrderReturn\ReturnStatusHistoryResource;

/**
 * Platform Admin's cross-tenant, read-only view. Shape matches the Tenant
 * resource — the difference between the two surfaces is scope (unscoped vs
 * tenant-filtered) and write access (none here), not fields.
 */
class ReturnRequestResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'order_id' => $this->order_id,
            'user_id' => $this->user_id,
            'return_number' => $this->return_number,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'reason' => $this->reason,
            'notes' => $this->notes,
            'refund_method' => $this->refund_method?->value,
            'refund_method_label' => $this->refund_method?->label(),
            'approved_by_type' => $this->approved_by_type,
            'approved_by_id' => $this->approved_by_id,
            'approved_at' => $this->approved_at,
            'rejected_at' => $this->rejected_at,
            'rejection_reason' => $this->rejection_reason,
            'received_at' => $this->received_at,
            'restocked_at' => $this->restocked_at,
            'refunded_at' => $this->refunded_at,
            'items' => ReturnItemResource::collection($this->whenLoaded('items')),
            'shipments' => ReturnShipmentResource::collection($this->whenLoaded('shipments')),
            'status_history' => ReturnStatusHistoryResource::collection($this->whenLoaded('statusHistory')),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
