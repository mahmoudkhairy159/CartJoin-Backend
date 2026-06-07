<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Tenant\Tenant\BaseTenant;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseTenantResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id'                => $this->id,
            'code'              => $this->code,
            'type'              => $this->type,
            'status'            => $this->status,
            'email'             => $this->email,
            'phone'             => $this->phone,
            'image_url'             => $this->image_url,
            'name'              => $this->name,
            'slug'              => $this->slug,
            'created_at'        => $this->created_at,
            'updated_at'        => $this->updated_at,
            'users_count'       => $this->users_count,

        ];
    }
}
