<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Query\Builder;
use Modules\PriceList\App\Repositories\CustomerSegmentPreviewRepository;
use Modules\PriceList\App\Repositories\UserGroupSegmentVersionRepository;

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

    public function handle(UserGroupSegmentVersionRepository $versions, CustomerSegmentPreviewRepository $segments): void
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

                    DB::table('user_group_members')->where('user_group_id', $groupId)
                        ->whereNotNull('segment_version_id')->delete();
                    $eligible = DB::query()->fromSub($matches, 'matches')->whereNotExists(
                        fn (Builder $excluded) => $excluded->selectRaw('1')->from('user_group_member_exclusions')
                            ->where('user_group_id', $groupId)->whereColumn('tenant_customer_id', 'matches.tenant_customer_id')
                    )->whereNotExists(
                        fn (Builder $existing) => $existing->selectRaw('1')->from('user_group_members')
                            ->where('user_group_id', $groupId)->whereColumn('user_id', 'matches.user_id')
                    );
                    DB::table('user_group_members')->insertUsing(
                        ['user_group_id', 'user_id', 'tenant_customer_id', 'segment_version_id', 'evaluated_at'],
                        $eligible->selectRaw('?, matches.user_id, matches.tenant_customer_id, ?, ?', [$groupId, $version->id, $at]),
                    );
                    $count = DB::query()->fromSub($matches, 'matches')->count();
                    $version->update(['match_count' => $count, 'evaluated_at' => $at, 'evaluation_failed_at' => null]);
                }, 3);
            } catch (\Throwable $exception) {
                $versions->version($this->tenantId, (int) $version->id)
                    ->where(fn ($query) => $query->whereNull('evaluated_at')->orWhere('evaluated_at', '<=', $evaluatedAt))
                    ->update(['evaluation_failed_at' => $evaluatedAt]);
                report(new \RuntimeException('Customer segment evaluation failed: '.$exception::class));
            }
        }
    }
}
