<?php

namespace Modules\Core\App\resources\Admin\SupportTicket;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\User\App\resources\Admin\User\UserResource;

class SupportTicketResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        $creatorResource = null;
        if ($this->creator) {
            if ($this->created_by_type === 'Modules\User\App\Models\User') {
                $creatorResource = new UserResource($this->creator);
            }
        }

        return [
            'id' => $this->id,
            'description' => $this->description,
            'image_url' => $this->image_url,
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'response' => $this->response,
            'created_by_type' => class_basename($this->created_by_type),
            'created_by_id' => $this->created_by_id,
            'created_by' => $this->when($this->created_by_id, function () {

                if ($this->created_by_type === 'Modules\User\App\Models\User') {
                    return [
                        'id' => $this->created_by_id,
                        'name' => $this->createdBy?->name,
                        'image_url' => $this->createdBy?->image_url,
                        'tenant' => [
                            'id' => $this->createdBy?->tenant?->id,
                            'name' => $this->createdBy?->tenant?->name,
                            'image_url' => $this->createdBy?->tenant?->image_url,
                        ],
                    ];
                }
            }),
            'created_at' => $this->created_at?->toISO8601String(),

            'updated_at' => $this->updated_at?->toISO8601String(),
            'reviewed_at' => $this->reviewed_at,
            'reviewed_by' => $this->whenLoaded('reviewedBy', function () {
                return [
                    'id' => $this->reviewedBy?->id,
                    'name' => $this->reviewedBy?->name,
                    'image_url' => $this->reviewedBy?->image_url,
                ];
            }),
        ];
    }
}
