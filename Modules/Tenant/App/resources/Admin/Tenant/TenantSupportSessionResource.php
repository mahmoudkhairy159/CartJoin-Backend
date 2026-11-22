<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Admin\Tenant;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TenantSupportSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->public_id, 'tenant_id' => $this->tenant_id,
            'reason' => $this->reason, 'expires_at' => $this->expires_at->toIso8601String()];
    }
}
