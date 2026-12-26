<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Modules\Storefront\App\DTOs\ShoppingJourneyContext;

interface BannerMeasurementRepositoryInterface
{
    public function journeyImpressions(ShoppingJourneyContext $context): Builder;

    public function insert(array $impression): void;

    public function aggregates(int $tenantId, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $retainedFrom): Builder;

    public function titles(int $tenantId, array $bannerIds): array;
}
