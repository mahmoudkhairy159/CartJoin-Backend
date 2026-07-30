<?php

declare(strict_types=1);

namespace Modules\Settings\App\Console;

use Illuminate\Console\Command;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;

/**
 * One-time backfill for tenants created before this module existed
 * (spec 032 Edge Cases). Idempotent — safe to re-run; tenants that already
 * have a settings row are skipped.
 */
class BackfillTenantSettingsCommand extends Command
{
    protected $signature = 'settings:backfill-tenant-settings';

    protected $description = 'Create a tenant_settings row, seeded from platform defaults, for every tenant that lacks one';

    public function handle(TenantSettingServiceInterface $tenantSettingService): int
    {
        $created = $tenantSettingService->backfillMissing();

        $this->info($created === 0
            ? 'All tenants already have a settings row — nothing to backfill.'
            : "Backfilled {$created} tenant settings row(s) from platform defaults.");

        return self::SUCCESS;
    }
}
