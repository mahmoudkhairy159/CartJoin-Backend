<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Modules\Core\App\Services\ReferenceDataCache;
use Modules\Storefront\App\Contracts\StorefrontCompositionServiceInterface;
use Modules\Storefront\App\Listeners\FlushStorefrontCacheOnVendorStatusChange;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Events\TenantVendorStatusChanged;
use Tests\TestCase;

class CacheInvalidationOnVendorSuspendTest extends TestCase
{
    public function test_event_listener_is_registered(): void
    {
        $this->assertNotEmpty(Event::getListeners(TenantVendorStatusChanged::class));
    }

    public function test_flush_reloads_settings_for_only_the_affected_tenant(): void
    {
        $this->assertSame('old-a', $this->settings(101, 'old-a'));
        $this->assertSame('old-b', $this->settings(102, 'old-b'));
        $this->assertSame('old-a', $this->settings(101, 'new-a'));

        app(StorefrontCompositionServiceInterface::class)->flushForTenant(101);

        $this->assertSame('new-a', $this->settings(101, 'new-a'));
        $this->assertSame('old-b', $this->settings(102, 'new-b'));
    }

    public function test_the_vendor_suspension_listener_invalidates_the_affected_tenant(): void
    {
        $this->assertSame('old', $this->settings(103, 'old'));

        app(FlushStorefrontCacheOnVendorStatusChange::class)->handle(new TenantVendorStatusChanged(
            tenantVendorId: 1,
            tenantId: 103,
            vendorId: 9,
            status: TenantVendorStatus::SUSPENDED,
            previousStatus: TenantVendorStatus::APPROVED,
        ));

        $this->assertSame('new', $this->settings(103, 'new'));
    }

    private function settings(int $tenantId, string $value): string
    {
        return app(ReferenceDataCache::class)->remember('storefront', $tenantId, 'home-settings', static fn (): string => $value);
    }
}
