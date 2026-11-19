<?php

declare(strict_types=1);

namespace Modules\Reports\App\Jobs;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Modules\Reports\App\Contracts\ReportServiceInterface;
use Modules\Tenant\App\Contracts\TenantExistenceReadInterface;
use Modules\Vendor\App\Contracts\VendorWorkspaceReadInterface;

final class GenerateProfitSnapshot implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, Queueable;

    public int $uniqueFor = 900;

    public function __construct(
        public readonly ?int $tenantId,
        public readonly ?int $vendorId,
        public readonly string $granularity,
        public readonly string $start,
        public readonly string $end,
    ) {
        $this->onQueue('exports');
    }

    public function uniqueId(): string
    {
        return implode(':', [$this->tenantId ?? 'platform', $this->vendorId ?? 'all', $this->granularity, $this->start, $this->end]);
    }

    public function handle(
        ReportServiceInterface $reports,
        TenantContextInterface $context,
        TenantExistenceReadInterface $tenants,
        VendorWorkspaceReadInterface $vendors,
    ): void {
        $generate = fn () => $reports->generateSnapshot('profit', $this->tenantId, $this->vendorId, $this->granularity, $this->start, $this->end);
        if ($this->tenantId === null) {
            abort_unless($this->vendorId === null, 404);
            $context->central($generate);

            return;
        }
        if (! $tenants->exists($this->tenantId) || ($this->vendorId !== null && ! $vendors->isApproved($this->tenantId, $this->vendorId))) {
            return;
        }

        $tenant = $context->resolve($this->tenantId, Surface::BACKGROUND_WORK);
        $context->run($tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, $generate);
    }
}
