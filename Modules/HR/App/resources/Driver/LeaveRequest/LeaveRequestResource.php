<?php

declare(strict_types=1);

namespace Modules\HR\App\resources\Driver\LeaveRequest;

use Illuminate\Http\Resources\Json\JsonResource;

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
            'type' => $this->type ? [
                'value' => $this->type->value,
                'label' => $this->type->label(),
            ] : null,
            'request_type' => $this->request_type ? [
                'value' => $this->request_type->value,
                'label' => $this->request_type->label(),
            ] : null,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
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

            // Approval information (limited for driver view)
            'approved_at' => $this->approved_at,

            // Timestamps
            'created_at'    => $this->created_at?->toISO8601String(),

            'updated_at'    => $this->updated_at?->toISO8601String(),
        ];
    }
}
