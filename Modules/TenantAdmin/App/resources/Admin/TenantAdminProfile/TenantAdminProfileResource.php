<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Admin\TenantAdminProfile;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\TenantAdmin\App\resources\Admin\TenantAdmin\TenantAdminResource;

class TenantAdminProfileResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray($request): array
    {
        return [
            'id'                        => $this->id,
            'admin_id'                  => $this->admin_id,
            'preferred_locale'          => $this->preferred_locale,
            'bio'                       => $this->bio,
            'preferences'               => $this->preferences,
            'additional_information'    => $this->additional_information,
            'date_of_birth'             => $this->date_of_birth,
            'gender'                    => $this->gender,
            'nationality'               => $this->nationality,
            'national_id'               => $this->national_id,
            'address'                   => $this->address,
  

            // Relationships
            'admin'                     => $this->whenLoaded('admin', function () {
                return new TenantAdminResource($this->admin);
            }),
        ];
    }
}
