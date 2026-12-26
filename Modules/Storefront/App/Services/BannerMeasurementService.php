<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Services;

use App\Contracts\Tenancy\TenantContextInterface;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Banner\App\Contracts\BannerDestinationServiceInterface;
use Modules\Banner\App\Contracts\BannerServiceInterface;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Banner\App\Models\Banner;
use Modules\Storefront\App\Contracts\BannerMeasurementInterface;
use Modules\Storefront\App\Contracts\BannerMeasurementRepositoryInterface;
use Modules\Storefront\App\Contracts\ShoppingMeasurementRepositoryInterface;
use Modules\Storefront\App\DTOs\ShoppingJourneyContext;
use Modules\Storefront\App\Support\ShoppingMeasurementTransaction;

final readonly class BannerMeasurementService implements BannerMeasurementInterface
{
    public const PLACEMENTS = [BannerPlacement::HOMEPAGE_HERO, BannerPlacement::HOMEPAGE_PROMO, BannerPlacement::PRODUCT_PAGE_SIDE];

    private const MAX_IMPRESSIONS_PER_JOURNEY = 100;

    public function __construct(
        private TenantContextInterface $tenant,
        private ShoppingMeasurementRepositoryInterface $journeys,
        private ShoppingMeasurementService $measurement,
        private BannerMeasurementRepositoryInterface $impressions,
        private BannerServiceInterface $banners,
        private BannerDestinationServiceInterface $destinations,
    ) {}

    public function record(ShoppingJourneyContext $context, int $bannerId, BannerPlacement $placement, string $viewId, bool $clicked): array
    {
        $ignored = ['recorded' => false, 'duplicate' => false];
        if ($context->state->disabled || ! in_array($placement, self::PLACEMENTS, true) || config('storefront.measurement_source_is_test', false)) {
            return $ignored;
        }

        try {
            $result = DB::transaction(function () use ($context, $bannerId, $placement, $viewId, $clicked, $ignored): array {
                $this->journeys->lockTenant($context->tenantId);
                $policy = $this->journeys->policy($context->tenantId, true);
                $journey = $this->journeys->journey($context->tenantId, $context->journeyId, true);
                if (! $journey || ! $journey->banner_measurement_allowed || $journey->is_test
                    || $this->measurement->status($journey, $policy) !== 'active'
                    || now()->utc()->lt($journey->admitted_at)
                    || ! $this->measurement->compatible($journey, ['kind' => $context->actor, 'hash' => $context->principalHash])) {
                    return $ignored;
                }

                $viewHash = hash('sha256', strtolower($viewId));
                $impressions = $this->impressions->journeyImpressions($context);
                $existing = (clone $impressions)->where('view_hash', $viewHash)->first();
                if ($existing) {
                    if ((int) $existing->banner_id !== $bannerId || (int) $existing->placement !== $placement->value) {
                        return $ignored + ['error' => 'event_conflict'];
                    }
                    if (! $clicked || $existing->clicked_at !== null) {
                        return ['recorded' => true, 'duplicate' => true];
                    }
                } elseif ($impressions->count() >= self::MAX_IMPRESSIONS_PER_JOURNEY) {
                    return $ignored;
                }

                $banner = $this->banners->findActiveBanner($bannerId, $placement, $context->tenantId);
                if ($banner === null || ($clicked && ! $this->hasDestination($banner, $context->tenantId))) {
                    return $ignored;
                }

                $now = now()->utc()->format('Y-m-d H:i:s.u');
                if ($existing) {
                    $impressions->where('id', $existing->id)->update(['clicked_at' => $now]);
                } else {
                    // A click can reach the server first. Its visible display shares the same view ID.
                    $this->impressions->insert([
                        'tenant_id' => $context->tenantId,
                        'journey_id' => $context->journeyId,
                        'banner_id' => $bannerId,
                        'placement' => $placement->value,
                        'view_hash' => $viewHash,
                        'impressed_at' => $now,
                        'clicked_at' => $clicked ? $now : null,
                    ]);
                }

                return ['recorded' => true, 'duplicate' => false];
            });
            ShoppingMeasurementTransaction::assertUsable();

            return $result;
        } catch (\Throwable $error) {
            $context->state->disabled = true;
            ShoppingMeasurementTransaction::failed($error);

            return $ignored;
        }
    }

    public function report(int $tenantId, CarbonImmutable $from, CarbonImmutable $to, int $page): array
    {
        abort_unless($this->tenant->id() === $tenantId, 404);
        $retainedFrom = CarbonImmutable::now('UTC')->subDays(180)->startOfDay();
        $aggregates = $this->impressions->aggregates($tenantId, $from->max($retainedFrom), $to, $retainedFrom);
        $byPlacement = (clone $aggregates)->addSelect('i.placement')->groupBy('i.placement')->get()->keyBy('placement');
        $banners = $aggregates->addSelect(['i.banner_id', 'i.placement'])
            ->groupBy('i.banner_id', 'i.placement')->orderByDesc('impressions')
            ->orderBy('i.banner_id')->orderBy('i.placement')->simplePaginate(25, ['*'], 'page', $page);
        $titles = $this->impressions->titles($tenantId, $banners->getCollection()->pluck('banner_id')->unique()->all());

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'retained_from' => $retainedFrom->toDateString(),
            'collection_enabled' => $this->measurement->policy($tenantId)['enabled'],
            'totals' => $this->metrics((int) $byPlacement->sum('impressions'), (int) $byPlacement->sum('clicks')),
            'placements' => array_map(fn (BannerPlacement $placement) => [
                'placement' => $placement->key(),
                ...$this->metrics((int) ($byPlacement[$placement->value]->impressions ?? 0), (int) ($byPlacement[$placement->value]->clicks ?? 0)),
            ], self::PLACEMENTS),
            'banners' => [
                'items' => $banners->getCollection()->map(fn ($row) => [
                    'banner_id' => (int) $row->banner_id,
                    'title' => $titles[$row->banner_id] ?? null,
                    'placement' => BannerPlacement::from((int) $row->placement)->key(),
                    ...$this->metrics((int) $row->impressions, (int) $row->clicks),
                ])->all(),
                'page' => $banners->currentPage(),
                'has_more' => $banners->hasMorePages(),
            ],
        ];
    }

    private function hasDestination(Banner $banner, int $tenantId): bool
    {
        if ($banner->destination_type === null) {
            return filled($banner->link_url);
        }

        return $this->destinations->publicUrl($tenantId, $banner->destination_type, $banner->destination_id, null) !== null;
    }

    private function metrics(int $impressions, int $clicks): array
    {
        return ['impressions' => $impressions, 'clicks' => $clicks, 'ctr' => $impressions === 0 ? null : $clicks / $impressions];
    }
}
