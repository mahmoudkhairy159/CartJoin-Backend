<?php

declare(strict_types=1);

namespace Modules\HR\App\resources\Admin\Payslip;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Driver\App\resources\Admin\Driver\DriverResource;

class PayslipResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            // Basic payslip information
            'id' => $this->id,
            'driver_id' => $this->driver_id,
            'pay_year' => $this->pay_year,
            'pay_month' => $this->pay_month,

            // Computed fields from model accessors
            'month_name' => $this->month_name,
            'formatted_period' => $this->formatted_period,

            // Attachment information
            'attachment_url' => $this->attachment_url,
            'attachment_type' => $this->attachment_type?->value,



            // Driver relationship
            'driver' => $this->whenLoaded('driver', function () {
                return new DriverResource($this->driver);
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

            'updated_at' => $this->updated_at
        ];
    }
}
