<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Modules\Storefront\App\DTOs\ShoppingJourneyContext;

interface BannerMeasurementRepositoryInterface
{
    public function insert(ShoppingJourneyContext $context, array $impression): void;

    public function titles(int $tenantId, array $bannerIds): array;

    public function findView(ShoppingJourneyContext $context, string $viewHash): ?object;

    public function countViews(ShoppingJourneyContext $context): int;

    public function recordClick(ShoppingJourneyContext $context, int $impressionId, string $clickedAt): void;

    public function placementTotals(int $tenantId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $retainedFrom): Collection;

    public function bannerTotals(int $tenantId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $retainedFrom, int $page): Paginator;
}
