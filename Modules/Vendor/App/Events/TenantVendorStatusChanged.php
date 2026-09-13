<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Modules\Vendor\App\Enums\TenantVendorStatus;

/**
 * Fired by TenantVendorService::transition() after a tenant-vendor association
 * changes status (approve / suspend / reject / reset-to-pending).
 *
 * Introduced by spec 073-storefront (research R4) so downstream modules —
 * notably Storefront's composition cache — can react to a vendor being
 * suspended without polling. The Storefront cache-flush listener subscribes
 * to this event; Vendor itself never imports Storefront (Constitution
 * Principle II).
 *
 * Additive and non-breaking: existing Vendor behavior is unchanged; the event
 * is simply now also dispatched.
 */
final class TenantVendorStatusChanged
{
    // Dispatchable gives the event the static `dispatch()` every other event
    // in the codebase is raised with; without it callers had to construct and
    // hand it to Event::dispatch() by hand, and `::dispatch()` was a fatal.
    use Dispatchable;

    public function __construct(
        public readonly int $tenantVendorId,
        public readonly int $tenantId,
        public readonly int $vendorId,
        public readonly TenantVendorStatus $status,
        public readonly ?TenantVendorStatus $previousStatus = null,
    ) {}
}
