<?php

declare(strict_types=1);

namespace Modules\Commission\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Commission\App\Queries\VendorStatementQuery;

/**
 * Queued vendor statement export — runs on the `exports` queue, dual-scoped
 * to vendor + tenant (no controller-embedded SQL).
 */
class ExportVendorStatementJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;


    public function __construct(
        public readonly int $tenantId,
        public readonly int $vendorId,
        public readonly int $currencyId,
        public readonly string $from,
        public readonly string $to,
        public readonly ?int $actorId = null,
        public readonly ?string $actorType = null,
    ) {
        // The queue cannot be a property: Queueable declares $queue with no
        // default, and redeclaring it with one is an incompatible trait
        // composition that fatals on class load under PHP 8.4.
        $this->onQueue('exports');
    }

    public function handle(VendorStatementQuery $query): void
    {
        $statement = $query->execute(
            $this->tenantId,
            $this->vendorId,
            $this->currencyId,
            $this->from,
            $this->to,
        );

        // In a production system this would write to a file/downloadable
        // artifact and notify the actor. For now we log completion — the
        // query is the contract SettlementPayout and the admin surface
        // consume directly via the synchronous endpoint.
        Log::info('Vendor statement export generated.', [
            'tenant_id' => $this->tenantId,
            'vendor_id' => $this->vendorId,
            'currency_id' => $this->currencyId,
            'rows' => count($statement['commissions']),
        ]);
    }
}
