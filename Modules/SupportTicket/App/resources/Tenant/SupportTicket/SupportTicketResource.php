<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\resources\Tenant\SupportTicket;

use Illuminate\Http\Resources\Json\JsonResource;

class SupportTicketResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'subject' => $this->subject,
            'description' => $this->description,
            'image_url' => $this->image_url,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'priority' => $this->priority?->value,
            'priority_label' => $this->priority?->label(),
            'response' => $this->response,
            'creator' => $this->whenLoaded('creator', function () {
                return [
                    'id' => $this->creator_id,
                    'type' => class_basename($this->creator_type),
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
