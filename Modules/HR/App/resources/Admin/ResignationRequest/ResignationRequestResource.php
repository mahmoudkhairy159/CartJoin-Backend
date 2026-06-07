<?php

declare(strict_types=1);

namespace Modules\HR\App\resources\Admin\ResignationRequest;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Driver\App\resources\Admin\Driver\DriverResource;
use Modules\Admin\App\resources\Admin\AdminResource;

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

            //'hr_comments' => $this->hr_comments,
            'reviewed_by' => $this->reviewed_by,
            'reviewed_at' => $this->reviewed_at,

            // Computed attributes
            'days_until_last_working_day' => $this->days_until_last_working_day,

            // Relationships
            'driver' => $this->whenLoaded('driver', function () {
                return new DriverResource($this->driver);
            }),

            'reviewed_by_admin' => $this->whenLoaded('reviewedBy', function () {
                return new AdminResource($this->reviewedBy);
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
