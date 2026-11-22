<?php

declare(strict_types=1);

namespace Modules\Tenant\App\resources\Tenant\TenantDomain;

use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Tenant\App\Enums\TenantDomainStatus;

final class TenantDomainResource extends JsonResource
{
    public function toArray($request): array
    {
        $pending = $this->status === TenantDomainStatus::PENDING;
        $primary = $this->primary_tenant_id !== null && $this->status === TenantDomainStatus::VERIFIED;

        return [
            'id' => $this->id,
            'hostname' => $this->hostname,
            'status' => $this->status->label(),
            'is_primary' => $primary,
            'txt_name' => $pending ? $this->resource->txtName() : null,
            'txt_value' => $pending ? $this->resource->txtValue() : null,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'canonical_url' => $primary ? 'https://'.$this->hostname : null,
        ];
    }
}
