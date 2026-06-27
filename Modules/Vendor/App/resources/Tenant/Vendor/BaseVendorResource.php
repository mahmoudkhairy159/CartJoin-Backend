<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Tenant\Vendor;

use Illuminate\Http\Resources\Json\JsonResource;

class BaseVendorResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'email' => $this->email,
            'phone' => $this->phone,
            'logo_url' => $this->logo_url,
            'website' => $this->website,
            'is_active' => $this->is_active,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
