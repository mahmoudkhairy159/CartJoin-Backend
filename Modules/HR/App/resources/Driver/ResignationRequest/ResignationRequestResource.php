<?php

declare(strict_types=1);

namespace Modules\HR\App\resources\Driver\ResignationRequest;

use Illuminate\Http\Resources\Json\JsonResource;

class ResignationRequestResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            // Basic resignation request information
            'id' => $this->id,
            'driver_id' => $this->driver_id,
            'last_working_day' => $this->last_working_day,
            'reason' => $this->reason,

            // Enum values and their labels
            'resignation_type' => $this->resignation_type?->value,
            'status' => $this->status?->value,
            'attachment_type' => $this->attachment_type?->value,


            'attachment_url' => $this->attachment_url,

            // Review information (limited for driver view)
            //'hr_comments' => $this->hr_comments,
            'reviewed_at' => $this->reviewed_at,

            // Computed attributes
            'days_until_last_working_day' => $this->days_until_last_working_day,

            // Timestamps
            'created_at'    => $this->created_at?->toISO8601String(),

            'updated_at'    => $this->updated_at?->toISO8601String(),
        ];
    }
}
