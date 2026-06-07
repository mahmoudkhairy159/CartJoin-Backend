<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Driver\TenantOwner;

use Illuminate\Http\Resources\Json\JsonResource;

class TenantOwnerResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id'            => $this->id,
            'tenant_id'     => $this->tenant_id,
            'name'          => $this->name,
            'title'         => $this->title,
            'image_url'         => $this->image_url,
            'phone'         => $this->phone,
            'email'         => $this->email,
            'status'        => $this->status,
            'created_at'    => $this->created_at,
            'updated_at'    => $this->updated_at,
        ];
    }
}
