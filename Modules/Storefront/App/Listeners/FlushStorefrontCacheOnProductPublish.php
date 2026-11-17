<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Listeners;

use Modules\Product\App\Events\ProductPublished;
use Modules\Product\App\Events\ProductUnpublished;
use Modules\Storefront\App\Contracts\StorefrontCompositionServiceInterface;

/**
 * Flushes the affected tenant's composed-page cache when a product crosses
 * the publish gate (goes live or comes down).
 *
 * Without this, a freshly published product kept serving a cached 404 detail
 * page — and an unpublished one stayed purchasable — until the 10-minute TTL
 * elapsed. Same whole-tenant flush and module placement rationale as
 * FlushStorefrontCacheOnVendorStatusChange: Storefront listens to Product
 * events so Product never imports Storefront (Principle II), and the purge is
 * scoped to the one affected tenant (Principle I).
 */
class FlushStorefrontCacheOnProductPublish
{
    public function __construct(
        protected StorefrontCompositionServiceInterface $compositionService,
    ) {}

    public function handle(ProductPublished|ProductUnpublished $event): void
    {
        $this->compositionService->flushForTenant($event->product->tenant_id);
    }
}
