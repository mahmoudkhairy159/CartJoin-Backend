<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\resources\Admin\Reports;

use Illuminate\Http\Resources\Json\JsonResource;

class ContactMessageReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'user_id' => $this->user_id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'subject' => $this->subject,
            'message' => $this->message,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'feedback' => $this->feedback,
            'assigned_to_id' => $this->assigned_to_id,
            'updated_by_id' => $this->updated_by_id,
            'updated_by_type' => $this->updated_by_type,
            'ip_address' => $this->ip_address,
            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),
        ];
    }
}
