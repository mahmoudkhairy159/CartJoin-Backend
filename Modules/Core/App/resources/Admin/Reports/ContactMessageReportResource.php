<?php

namespace Modules\Core\App\resources\Admin\Reports;

use Illuminate\Http\Resources\Json\JsonResource;

class ContactMessageReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'email'         => $this->email,
            'phone'    => $this->phone,
            'name'          => $this->name,
            'user_id' => $this->user_id,
            'message'        => $this->message,
            'feedback'        => $this->feedback,
            'status'        => $this->status,
            'created_at'    => $this->created_at,
            'updated_at'    => $this->updated_at,
        ];
    }
}
