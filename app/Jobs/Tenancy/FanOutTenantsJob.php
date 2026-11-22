<?php

declare(strict_types=1);

namespace App\Jobs\Tenancy;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Tenant\App\Models\Tenant;

final class FanOutTenantsJob implements RunsWithoutTenancy, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * @param  class-string  $tenantJobClass
     * @param  array<int, mixed>  $arguments
     */
    public function __construct(
        public readonly string $tenantJobClass,
        public readonly array $arguments = [],
        public readonly string $childQueue = 'maintenance',
    ) {
        $this->onQueue('maintenance');
    }

    public function handle(): void
    {
        Tenant::withoutActiveScope()
            ->when(! is_a($this->tenantJobClass, ServicesExistingTenantObligations::class, true), fn ($tenants) => $tenants->where('is_active', 1))
            ->select('id')
            ->orderBy('id')
            ->chunkById(100, function ($tenants): void {
                foreach ($tenants as $tenant) {
                    $jobClass = $this->tenantJobClass;
                    $jobClass::dispatch((int) $tenant->getKey(), ...$this->arguments)
                        ->onQueue($this->childQueue);
                }
            });
    }
}
