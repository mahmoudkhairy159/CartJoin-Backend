<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\AuditLog\App\Contracts\AuditLogServiceInterface;
use Modules\PriceList\App\Contracts\CustomerSegmentPreviewInterface;
use Modules\PriceList\App\Jobs\EvaluateGroupSegments;
use Modules\PriceList\App\Models\UserGroupSegmentVersion;
use Modules\PriceList\App\Repositories\CustomerSegmentPreviewRepository;
use Modules\PriceList\App\Repositories\UserGroupSegmentVersionRepository;

final readonly class CustomerSegmentPreviewService implements CustomerSegmentPreviewInterface
{
    public function __construct(
        private CustomerSegmentPreviewRepository $segments,
        private UserGroupSegmentVersionRepository $versions,
        private AuditLogServiceInterface $audit,
    ) {}

    public function preview(int $tenantId, int $days, int $minimumOrders, ?string $minimumNetSpend): array
    {
        $currency = $minimumNetSpend === null ? null : $this->segments->storeCurrency($tenantId);
        abort_if($minimumNetSpend !== null && $currency === null, 409);

        $evaluatedAt = CarbonImmutable::now('UTC');
        $since = $evaluatedAt->subDays($days);
        $count = $this->segments->countMatches($tenantId, $since, $evaluatedAt, $minimumOrders, $minimumNetSpend,
            $currency ? (int) $currency->id : null);

        return [
            'count' => $count,
            'since' => $since->toIso8601String(),
            'evaluated_at' => $evaluatedAt->toIso8601String(),
            'currency_code' => $currency?->code,
        ];
    }

    public function current(int $tenantId, int $groupId): ?array
    {
        $this->versions->group($tenantId, $groupId);
        $version = $this->versions->current($tenantId, $groupId);

        return $version ? $this->present($version) : null;
    }

    public function publish(int $tenantId, int $groupId, array $criteria, Model $actor): array
    {
        abort_unless(isset($criteria['expected_revision']), 422);

        return DB::transaction(function () use ($tenantId, $groupId, $criteria, $actor): array {
            $group = $this->versions->group($tenantId, $groupId, true);
            $previous = (int) ($this->versions->current($tenantId, $groupId)?->revision ?? 0);
            abort_if($group->archived_at !== null || $previous !== (int) $criteria['expected_revision'], 409);
            $threshold = $criteria['minimum_net_spend'] ?? null;
            $currency = $threshold === null ? null : $this->segments->storeCurrency($tenantId);
            abort_if($threshold !== null && $currency === null, 409);

            $version = UserGroupSegmentVersion::query()->create([
                'tenant_id' => $tenantId,
                'user_group_id' => $groupId,
                'revision' => $previous + 1,
                'days' => $criteria['days'],
                'minimum_orders' => $criteria['minimum_orders'],
                'minimum_net_spend' => $threshold,
                'currency_id' => $currency?->id,
            ]);
            $this->audit->recordTransactional($tenantId, 'user_group.segment_published', $group, ['revision' => $version->revision], $actor);
            EvaluateGroupSegments::dispatch($tenantId)->afterCommit();

            return $this->present($version);
        }, 3);
    }

    public function refresh(int $tenantId, int $groupId): void
    {
        $group = $this->versions->group($tenantId, $groupId);
        abort_if($group->archived_at !== null || ! $this->versions->current($tenantId, $groupId), 409);
        EvaluateGroupSegments::dispatch($tenantId);
    }

    private function present(UserGroupSegmentVersion $version): array
    {
        return [
            'revision' => $version->revision,
            'days' => $version->days,
            'minimum_orders' => $version->minimum_orders,
            'minimum_net_spend' => $version->minimum_net_spend,
            'match_count' => $version->match_count,
            'evaluated_at' => $version->evaluated_at?->toIso8601String(),
            'evaluation_failed_at' => $version->evaluation_failed_at?->toIso8601String(),
        ];
    }
}
