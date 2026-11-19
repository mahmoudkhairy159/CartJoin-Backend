<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Console;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use App\Exceptions\Tenancy\TenantNotResolvable;
use Illuminate\Console\Command;
use Modules\PriceList\App\Contracts\PriceListVersionServiceInterface;

final class BackfillPriceListVersions extends Command
{
    protected $signature = 'price-lists:backfill-versions {tenant} {--apply : Snapshot legacy lists and enable versioned management}';

    protected $description = 'Inventory price lists and tiers that still use legacy storage for one tenant';

    public function handle(TenantContextInterface $tenantContext, PriceListVersionServiceInterface $versions): int
    {
        $tenantId = filter_var($this->argument('tenant'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($tenantId === false) {
            $this->error('Select an existing active tenant ID.');

            return self::FAILURE;
        }

        try {
            $tenant = $tenantContext->resolve($tenantId, Surface::CONSOLE);
        } catch (TenantNotResolvable) {
            $this->error('Select an existing active tenant ID.');

            return self::FAILURE;
        }

        $apply = (bool) $this->option('apply');
        $counts = $tenantContext->run($tenant, Surface::CONSOLE, Origin::UNIT_OF_WORK, fn (): array => $versions->backfillLegacy($apply));
        $this->info($apply ? 'Legacy versions were created.' : 'Dry run. Legacy price lists remain editable.');
        $this->line(sprintf('Price lists: %d. Quantity breaks: %d.', $counts['lists'], $counts['tiers']));

        return self::SUCCESS;
    }
}
