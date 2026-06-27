<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\Vendor\Vendor;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Self-service resource used by the vendor portal (vendor-api guard) to
 * represent the acting vendor's own organization profile.
 */
class VendorResource extends JsonResource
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
            'description' => $this->description,
            'translations' => $this->translations,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
