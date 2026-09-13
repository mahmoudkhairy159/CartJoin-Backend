<?php

declare(strict_types=1);

namespace Modules\Product\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\Importable;
use Maatwebsite\Excel\Facades\Excel;
use Modules\Product\App\Imports\ProductImportSheet;

class ImportProductsJob implements ShouldQueue
{
    use Dispatchable, Importable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    /**
     * Process in chunks of 500 rows per spec assumption to prevent timeouts.
     */
    public int $chunkSize = 500;


    public function __construct(
        public string $filePath,
        public int $tenantId,
        int $chunkSize = 500,
        public bool $override = true,
    ) {
        // $queue cannot be a property: redeclaring Queueable's is an
        // incompatible trait composition that fatals on class load.
        $this->onQueue('imports');
        $this->chunkSize = max(100, $chunkSize);
    }

    public function handle(): void
    {
        Excel::import(
            new ProductImportSheet($this->tenantId, $this->override),
            $this->filePath,
            's3'
        );

        // Clean up the staged import file once processed.
        Storage::disk('s3')->delete($this->filePath);
    }
}
