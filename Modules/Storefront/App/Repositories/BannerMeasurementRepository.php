<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Repositories;

use App\Scopes\ActiveScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Modules\Banner\App\Models\Banner;
use Modules\Storefront\App\Contracts\BannerMeasurementRepositoryInterface;
use Modules\Storefront\App\DTOs\ShoppingJourneyContext;

final class BannerMeasurementRepository implements BannerMeasurementRepositoryInterface
{
    public function journeyImpressions(ShoppingJourneyContext $context): Builder
    {
        return DB::table('shopping_banner_impressions')
            ->where('tenant_id', $context->tenantId)->where('journey_id', $context->journeyId);
    }

    public function insert(array $impression): void
    {
        DB::table('shopping_banner_impressions')->insert($impression);
    }

    public function aggregates(int $tenantId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $retainedFrom): Builder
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
}
