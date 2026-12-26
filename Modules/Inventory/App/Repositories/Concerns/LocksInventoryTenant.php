<?php

declare(strict_types=1);

namespace Modules\Inventory\App\Repositories\Concerns;

use Illuminate\Support\Facades\DB;

/** Serialize stock changes with branch assignment edits and location retention checks. */
trait LocksInventoryTenant
{
    public function lockTenant(int $tenantId): void
    {
        DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->firstOrFail();
    }
}
