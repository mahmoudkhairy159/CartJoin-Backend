<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\App\resources\Tenant\TenantAdmin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TenantAdminInvitationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role_id' => $this->role_id,
            'branch_ids' => $this->branch_ids,
            'status' => $this->resource->status(),
            'expires_at' => $this->expires_at->toISOString(),
            'created_at' => $this->created_at->toISOString(),
        ];
    }
}
