<?php

declare(strict_types=1);

namespace Modules\HR\App\resources\Admin\LeaveRequest;

use Carbon\Carbon;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Driver\App\resources\Admin\Driver\ShortDriverResource;

class LeaveRequestResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            // Basic leave request information
            'id' => $this->id,
            'driver' => $this->whenLoaded('driver', function () {
                return new ShortDriverResource($this->driver->load(['vehicle', 'license']));
            }),
            'type' => $this->type ? [
                'value' => $this->type->value,
                'label' => $this->type->label(),
            ] : null,
            'request_type' => $this->request_type ? [
                'value' => $this->request_type->value,
                'label' => $this->request_type->label(),
            ] : null,
            'start_date' => $this->start_date,
            'start_date_name' => $this->start_date ? Carbon::parse($this->start_date)->translatedFormat('l') : null,
            'end_date' => $this->end_date,
            'end_date_name' => $this->end_date ? Carbon::parse($this->end_date)->translatedFormat('l') : null,
            // Only include start_time and end_time if is_half_day is true
            ...($this->is_half_day ? [
                'start_time' => $this->start_time,
                'end_time' => $this->end_time,
                'total_days' => $this->total_days,
            ] : []),
            'is_half_day' => $this->is_half_day,

            'reason' => $this->reason,

            // Status and attachment
            'status' => $this->status ? [
                'value' => $this->status->value,
                'label' => $this->status->label(),
            ] : null,
            'attachment_url' => $this->attachment_url,
            'attachment_type' => $this->attachment_type?->value,
            'hr_comments' => $this->hr_comments,

            // Approval information
            'approved_by' => $this->approved_by,
            'approved_at' => $this->approved_at,

            'approver' => $this->whenLoaded('approver', function () {
                return $this->approver ? [
                    'name' => $this->approver->name ?? null,
                    'image_url' => $this->approver->image_url ?? null,
                    'role_name' => $this->approver->role?->name ?? null,
                ] : null;
            }),

            // Audit trail
            'created_by' => $this->when($this->created_by_id, [
                'id' => $this->created_by_id,
                'type' => \Illuminate\Support\Str::snake(class_basename($this->createdBy)),
                'name' => $this->createdBy?->name,
                'email' => $this->createdBy?->email,
                'image_url' => $this->createdBy?->image_url,
            ]),

            'updated_by' => $this->when($this->updated_by_id, [
                'id' => $this->updated_by_id,
                'type' => \Illuminate\Support\Str::snake(class_basename($this->updatedBy)),
                'name' => $this->updatedBy?->name,
                'email' => $this->updatedBy?->email,
                'image_url' => $this->updatedBy?->image_url,
            ]),

            // Timestamps
            'created_at'    => $this->created_at?->toISO8601String(),

            'updated_at'    => $this->updated_at?->toISO8601String(),
        ];
    }
}
