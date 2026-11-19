<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Invoice\App\Contracts\InvoiceSequenceAuditInterface;

final class RefreshInvoiceSequenceAuditJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAwareJob;

    public int $tries = 3;

    public int $uniqueFor = 3600;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function uniqueId(): string
    {
        return (string) $this->tenantId;
    }

    public function handle(InvoiceSequenceAuditInterface $audit): void
    {
        $audit->refresh($this->tenantId);
    }
}
