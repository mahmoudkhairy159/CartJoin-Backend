<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\SettlementPayout\App\Contracts\SettlementSettingServiceInterface;

class CloseDueSettlementPeriodsJob implements ShouldBeUnique, ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public const MAX_WINDOWS = 12;

    public int $uniqueFor = 3600;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public readonly int $tenantId, public readonly int $vendorId)
    {
        $this->onQueue('maintenance');
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->vendorId;
    }

    public function handle(SettlementSettingServiceInterface $settings): void
    {
        $cutoff = CarbonImmutable::now('UTC');
        for ($window = 0; $window < self::MAX_WINDOWS; $window++) {
            if (! $settings->advanceDueSchedule($this->tenantId, $this->vendorId, $cutoff)) {
                break;
            }
        }
    }
}
