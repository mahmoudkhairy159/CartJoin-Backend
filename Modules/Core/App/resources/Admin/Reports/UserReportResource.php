<?php

namespace Modules\Core\App\resources\Admin\Reports;

use Illuminate\Http\Resources\Json\JsonResource;

class UserReportResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'is_active' => $this->is_active,
            'blocked' => $this->blocked,
            'image_url' => $this->image_url,
            'created_at' => $this->created_at?->toISO8601String(),

            'updated_at' => $this->updated_at?->toISO8601String(),
            'last_login_at' => $this->last_login_at,
        ];
    }
}
