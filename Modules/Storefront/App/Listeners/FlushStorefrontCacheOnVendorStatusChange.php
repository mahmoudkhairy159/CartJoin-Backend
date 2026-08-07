<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Listeners;

use Modules\Storefront\App\Contracts\StorefrontCompositionServiceInterface;
use Modules\Vendor\App\Events\TenantVendorStatusChanged;

/**
 * Flushes the affected tenant's composed-page cache when a vendor's
 * tenant-vendor status changes (REQ-073-006 / research R4).
 *
 * The purge is scoped to the ONE affected tenant (`$event->tenantId`) —
 * flushing tenant A never touches tenant B's cache (Constitution Principle I).
 * The listener lives in Storefront, not Vendor, so Vendor never imports
 * Storefront (Principle II).
 *
 * The whole-tenant flush (rather than "only pages containing that vendor's
 * products") is a deliberate simplicity choice documented in research R4: a
 * vendor->cache-key index is more state to keep correct than it is worth, and
 * a partial flush risks leaving a page half-stale.
 */
class FlushStorefrontCacheOnVendorStatusChange
{
    public function __construct(
        protected StorefrontCompositionServiceInterface $compositionService,
    ) {}

    public function handle(TenantVendorStatusChanged $event): void
    {
        $this->compositionService->flushForTenant($event->tenantId);
    }
}
