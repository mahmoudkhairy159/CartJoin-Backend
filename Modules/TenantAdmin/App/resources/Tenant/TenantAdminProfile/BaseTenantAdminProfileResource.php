<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Tenant\TenantAdminProfile;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Lean nested profile — no reverse `admin` relation (avoids circular nesting).
 * Detail endpoints that need the full shape use {@see TenantAdminProfileResource}.
 */
class BaseTenantAdminProfileResource extends JsonResource
{
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'admin_id' => $this->admin_id,
            'preferred_locale' => $this->preferred_locale,
            'bio' => $this->bio,
            'date_of_birth' => $this->date_of_birth,
            'gender' => $this->gender,
            'nationality' => $this->nationality,
        ];
    }
}
