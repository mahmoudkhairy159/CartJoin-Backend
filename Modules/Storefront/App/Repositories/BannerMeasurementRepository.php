<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Repositories;

use App\Scopes\ActiveScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Banner\App\Models\Banner;
use Modules\Storefront\App\Contracts\BannerMeasurementRepositoryInterface;
use Modules\Storefront\App\DTOs\ShoppingJourneyContext;

final class BannerMeasurementRepository implements BannerMeasurementRepositoryInterface
{
    private function journeyImpressions(ShoppingJourneyContext $context): Builder
    {
        return DB::table('shopping_banner_impressions')
            ->where('tenant_id', $context->tenantId)->where('journey_id', $context->journeyId);
    }

    public function insert(ShoppingJourneyContext $context, array $impression): void
    {
        $stored = DB::table('shopping_banner_impressions')->insert([
            'tenant_id' => $context->tenantId, 'journey_id' => $context->journeyId,
        ] + $impression);
        if (! $stored) {
            throw new \RuntimeException('Banner impression was not recorded.');
        }
    }

    private function aggregates(int $tenantId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $retainedFrom): Builder
    {
        return DB::table('shopping_banner_impressions as i')
            ->join('shopping_journeys as j', function (JoinClause $join): void {
                $join->on('j.id', '=', 'i.journey_id')->on('j.tenant_id', '=', 'i.tenant_id');
            })
            ->where('i.tenant_id', $tenantId)
            ->where('i.impressed_at', '>=', $from)
            ->where('i.impressed_at', '<', $to->addDay())
            ->where('j.admitted_at', '>=', $retainedFrom)
            ->where('j.is_test', 0)
            ->selectRaw('COUNT(*) as impressions, COUNT(i.clicked_at) as clicks');
    }

    public function titles(int $tenantId, array $bannerIds): array
    {
        return Banner::query()->withoutGlobalScope(ActiveScope::class)
            ->where('tenant_id', $tenantId)->where('is_published', 1)->whereKey($bannerIds)
            ->with('translations')->get()
            ->mapWithKeys(fn (Banner $banner) => [$banner->id => $banner->publishedVersion()->title])
            ->all();
    }

    public function findView(ShoppingJourneyContext $context, string $viewHash): ?object
    {
        return $this->journeyImpressions($context)->where('view_hash', $viewHash)->first();
    }

    public function countViews(ShoppingJourneyContext $context): int
    {
        return $this->journeyImpressions($context)->count();
    }

    public function recordClick(ShoppingJourneyContext $context, int $impressionId, string $clickedAt): void
    {
        $written = $this->journeyImpressions($context)->where('id', $impressionId)
            ->whereNull('clicked_at')->update(['clicked_at' => $clickedAt]);
        if ($written !== 1) {
            throw new \RuntimeException('Banner click was not recorded.');
        }
    }

    public function placementTotals(int $tenantId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $retainedFrom): Collection
    {
        return $this->aggregates($tenantId, $from, $to, $retainedFrom)
            ->addSelect('i.placement')->groupBy('i.placement')->get()->keyBy('placement');
    }

    public function bannerTotals(int $tenantId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $retainedFrom, int $page): Paginator
    {
        return $this->aggregates($tenantId, $from, $to, $retainedFrom)
            ->addSelect(['i.banner_id', 'i.placement'])
            ->groupBy('i.banner_id', 'i.placement')->orderByDesc('impressions')
            ->orderBy('i.banner_id')->orderBy('i.placement')->simplePaginate(25, ['*'], 'page', $page);
    }
}
