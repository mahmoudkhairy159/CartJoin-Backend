<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\PriceList\App\Contracts\CustomerSegmentPreviewRepositoryInterface;
use Modules\PriceList\App\Contracts\UserGroupSegmentVersionRepositoryInterface;

final class EvaluateGroupSegments implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable, TenantAwareJob;

    public int $uniqueFor = 300;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function uniqueId(): string
    {
        return (string) $this->tenantId;
    }

    public function handle(UserGroupSegmentVersionRepositoryInterface $versions, CustomerSegmentPreviewRepositoryInterface $segments): void
    {
        $evaluatedAt = CarbonImmutable::now('UTC');
        foreach ($versions->activeVersions($this->tenantId) as $version) {
            try {
                DB::transaction(function () use ($versions, $segments, $version): void {
                    $groupId = (int) $version->user_group_id;
                    $group = $versions->group($this->tenantId, $groupId, lock: true);
                    if ($group->archived_at !== null || $versions->current($this->tenantId, $groupId)?->id !== $version->id) {
                        return;
                    }

                    $at = CarbonImmutable::now('UTC');
                    $matches = $segments->matchingCustomers($this->tenantId, $at->subDays((int) $version->days), $at,
                        (int) $version->minimum_orders, $version->minimum_net_spend,
                        $version->currency_id === null ? null : (int) $version->currency_id);

                    $versions->replaceAutomatic($version, $matches, $at);
                }, 3);
            } catch (\Throwable $exception) {
                $versions->recordFailure($this->tenantId, (int) $version->id, $evaluatedAt);
                report(new \RuntimeException('Customer segment evaluation failed: '.$exception::class));
            }
        }
    }
}
