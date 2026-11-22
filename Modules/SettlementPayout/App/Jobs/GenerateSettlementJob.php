<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementSettingServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;

/**
 * Generate one settlement for a relationship/window. Carries only scalar
 * scope; safe to retry — overlapping/repeat generation collapses to one
 * statement via period uniqueness inside the service. Runs on `default`.
 */
class GenerateSettlementJob implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $vendorId,
        public readonly int $currencyId,
        public readonly string $periodStart,
        public readonly string $periodEnd,
        public readonly string $timezone,
        public readonly bool $scheduled = false,
    ) {
        $this->onQueue('default');
    }

    public function handle(
        SettlementGenerationServiceInterface $generation,
        SettlementSettingServiceInterface $settings,
    ): void {
        $period = $settings->resolvePeriodForWindow(
            $this->tenantId,
            $this->vendorId,
            $this->periodStart,
            $this->periodEnd,
            $this->currencyId,
        );

        $result = $generation->generate(new SettlementGenerationData(
            tenantId: $this->tenantId,
            vendorId: $this->vendorId,
            currencyId: $this->currencyId,
            period: $period,
            scheduled: $this->scheduled,
        ));

        Log::info('SettlementPayout generation completed', [
            'tenant_id' => $this->tenantId,
            'vendor_id' => $this->vendorId,
            'currency_id' => $this->currencyId,
            'outcome' => $result->outcome,
            'settlement_id' => $result->settlement?->id,
        ]);
    }

    public function tags(): array
    {
        return [
            'tenant:'.$this->tenantId,
            'vendor:'.$this->vendorId,
        ];
    }
}
