<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Tenant\App\Events\MerchantScopeDeleting;

final class DeleteTenantPriceLists
{
    public function handle(MerchantScopeDeleting $event): void
    {
        if (Schema::hasTable('price_lists')) {
            // Deleting the parent list cascades to its versions, tiers and CSV runs
            // before the tenant's group cascade encounters their restrictive FKs.
            DB::table('price_lists')->where('tenant_id', $event->tenantId)->delete();
        }
    }
}
