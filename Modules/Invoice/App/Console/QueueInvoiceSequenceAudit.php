<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Console;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Command;
use Modules\Invoice\App\Jobs\RefreshInvoiceSequenceAuditJob;
use Modules\Tenant\App\Models\Tenant;

final class QueueInvoiceSequenceAudit extends Command
{
    protected $signature = 'invoice:queue-sequence-audit {tenant? : Limit to one active tenant}';

    protected $description = 'Queue read-only invoice sequence diagnostics';

    public function handle(): int
    {
        $tenant = $this->argument('tenant');
        if ($tenant === null) {
            FanOutTenantsJob::dispatch(RefreshInvoiceSequenceAuditJob::class);

            return self::SUCCESS;
        }

        $id = filter_var($tenant, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || ! Tenant::query()->whereKey($id)->where('is_active', 1)->exists()) {
            $this->error('Active tenant not found.');

            return self::INVALID;
        }

        RefreshInvoiceSequenceAuditJob::dispatch($id);

        return self::SUCCESS;
    }
}
