<?php

declare(strict_types=1);

namespace Modules\ContactMessage\App\resources\Admin\ContactMessage;

use Illuminate\Http\Resources\Json\JsonResource;

class ContactMessageResource extends JsonResource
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
            'ip_address' => $this->ip_address,
            'assigned_to_id' => $this->assigned_to_id,
            'assigned_to_name' => $this->whenLoaded('assignedTo', fn () => $this->assignedTo?->name),
            'updated_by_id' => $this->updated_by_id,
            'updated_by_type' => $this->updated_by_type,
            'updated_by_name' => $this->whenLoaded('updatedBy', fn () => $this->updatedBy?->name),
            'user_name' => $this->whenLoaded('user', fn () => $this->user?->name),
            'tenant_name' => $this->whenLoaded('tenant', fn () => $this->tenant?->name),
            'replies_count' => $this->whenCounted('replies', $this->replies_count),
            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),
        ];
    }
}
