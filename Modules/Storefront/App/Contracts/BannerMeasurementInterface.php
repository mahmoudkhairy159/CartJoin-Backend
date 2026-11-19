<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Contracts;

use Carbon\CarbonImmutable;
use Modules\Banner\App\Enums\BannerPlacement;
use Modules\Storefront\App\DTOs\ShoppingJourneyContext;

interface BannerMeasurementInterface
{
    public function record(ShoppingJourneyContext $context, int $bannerId, BannerPlacement $placement, string $viewId, bool $clicked): array;

    public function report(int $tenantId, CarbonImmutable $from, CarbonImmutable $to, int $page): array;
}
