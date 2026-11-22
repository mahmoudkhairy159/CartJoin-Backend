<?php

declare(strict_types=1);

namespace Modules\Vendor\App\resources\User\Vendor;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public storefront resource (user-api guard). Exposes only the fields a
 * customer-facing surface needs — no internal email/phone/commission data.
 */
class VendorResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'logo_url' => $this->logo_url,
            'website' => $this->website,
            'description' => $this->description,
            'fulfillment' => $this->when(isset($this->public_fulfillment), fn () => (object) $this->public_fulfillment),
        ];
    }
}
