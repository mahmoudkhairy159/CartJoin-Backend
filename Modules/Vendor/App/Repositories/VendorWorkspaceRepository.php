<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Repositories;

use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Vendor\App\Models\TenantVendor;

/** Both workspace writers lock the tenant before resolving its seller link. */
abstract class VendorWorkspaceRepository extends CustomBaseRepository
{
    public function model(): string
    {
        return TenantVendor::class;
    }

    protected function lockStore(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
    }

    protected function tenantLink(int $tenantId, int $linkId, bool $lock = false): TenantVendor
    {
        return TenantVendor::query()->where('tenant_id', $tenantId)
            ->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($linkId);
    }
}
