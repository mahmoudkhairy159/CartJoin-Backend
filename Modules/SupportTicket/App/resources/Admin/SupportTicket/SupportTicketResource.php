<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\resources\Admin\SupportTicket;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\User\App\Models\User;
use Modules\User\App\resources\Admin\User\UserResource;

class SupportTicketResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        $creator = null;
        if ($this->creator) {
            if ($this->creator_type === User::class) {
                $creator = new UserResource($this->creator);
            } else {
                $creator = [
                    'id' => $this->creator_id,
                    'type' => class_basename($this->creator_type),
                ];
            }
        }

        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'tenant_name' => $this->whenLoaded('tenant', fn () => $this->tenant?->name),
            'subject' => $this->subject,
            'description' => $this->description,
            'image_url' => $this->image_url,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'priority' => $this->priority?->value,
            'priority_label' => $this->priority?->label(),
            'response' => $this->response,
            'creator' => $creator,
            'assigned' => $this->whenLoaded('assigned', function () {
                return [
                    'id' => $this->assigned_id,
                    'type' => class_basename($this->assigned_type),
                ];
            }),
            'reviewed_by' => $this->whenLoaded('reviewedBy', function () {
                return [
                    'id' => $this->reviewedBy?->id,
                    'name' => $this->reviewedBy?->name,
                ];
            }),
            'reviewed_at' => $this->reviewed_at?->toISO8601String(),
            'created_at' => $this->created_at?->toISO8601String(),
            'updated_at' => $this->updated_at?->toISO8601String(),
        ];
    }
}
