<?php

declare(strict_types=1);

namespace Modules\Product\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Product\App\Contracts\ProductImportServiceInterface;

class ImportProductsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    /**
     * Process in chunks of 500 rows per spec assumption to prevent timeouts.
     */
    public int $tries = 1;

    public function __construct(
        public int $importId,
        public int $tenantId,
        public bool $override = true,
    ) {
        // $queue cannot be a property: redeclaring Queueable's is an
        // incompatible trait composition that fatals on class load.
        $this->onQueue('imports');
    }

    public function handle(ProductImportServiceInterface $imports): void
    {
        $imports->run($this->importId, $this->tenantId, $this->override);
    }

    public function failed(\Throwable $error): void
    {
        app(ProductImportServiceInterface::class)->failed($this->importId, $this->tenantId);
    }
}
