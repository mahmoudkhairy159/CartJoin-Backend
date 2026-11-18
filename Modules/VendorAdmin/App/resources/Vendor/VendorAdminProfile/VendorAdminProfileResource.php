<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\App\resources\Vendor\VendorAdminProfile;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\VendorAdmin\App\resources\Vendor\VendorAdmin\VendorAdminResource;

class VendorAdminProfileResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'admin_id' => $this->admin_id,
            'preferred_locale' => $this->preferred_locale,
            'bio' => $this->bio,
            'preferences' => $this->preferences,
            'additional_information' => $this->additional_information,
            'date_of_birth' => $this->date_of_birth,
            'gender' => $this->gender,
            'nationality' => $this->nationality,
            'national_id' => $this->national_id,

            // Relationships
            'admin' => $this->whenLoaded('admin', function () {
                return new VendorAdminResource($this->admin);
            }),
        ];
    }
}
