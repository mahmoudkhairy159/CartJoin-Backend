<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Listeners;

use Modules\Product\App\Events\ProductPublished;
use Modules\Product\App\Events\ProductUnpublished;
use Modules\RecommendationEngine\App\Services\RecommendationService;

/**
 * A product leaving (or joining) the published catalog changes what every
 * rail may serve.
 *
 * Rails are cached per tenant for up to their TTL and nothing used to
 * invalidate them on a catalog change, so an unpublished product kept being
 * recommended — with a dead link at the end of it — until the entry expired.
 */
final class FlushRecommendationsOnCatalogChange
{
    public function __construct(
        private readonly RecommendationService $recommendations,
    ) {}

    public function handle(ProductPublished|ProductUnpublished $event): void
    {
        $tenantId = (int) $event->product->tenant_id;

        if ($tenantId > 0) {
            $this->recommendations->flushForTenant($tenantId);
        }
    }
}
