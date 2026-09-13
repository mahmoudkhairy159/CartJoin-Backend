<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Modules\Storefront\App\Contracts\StorefrontCompositionServiceInterface;
use Modules\Storefront\App\Support\StorefrontCacheKeys;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Events\TenantVendorStatusChanged;
use Tests\TestCase;

/**
 * REQ-073-006 — a TenantVendorStatusChanged event flushes the affected
 * tenant's composed-page cache, scoped to that one tenant.
 *
 * Tests the cache-mechanism contract directly (the integration with the real
 * Vendor transition is covered by the Vendor module's own event test). The
 * composition data is exercised by the composition-service tests; here we
 * assert the cache-key lifecycle and tenant-scoping of the flush.
 */
class CacheInvalidationOnVendorSuspendTest extends TestCase
{
    use RefreshDatabase;

    private StorefrontCompositionServiceInterface $composition;

    protected function setUp(): void
    {
        parent::setUp();
        $this->composition = app(StorefrontCompositionServiceInterface::class);
    }

    public function test_event_listener_is_registered(): void
    {
        $listeners = Event::getListeners(TenantVendorStatusChanged::class);

        $this->assertNotEmpty($listeners, 'A listener must be registered for TenantVendorStatusChanged.');
    }

    public function test_flush_for_tenant_clears_that_tenants_cached_keys(): void
    {
        $tenantId = 101;
        $key = StorefrontCacheKeys::home($tenantId, 'en', 1);
        $this->seedComposedPage($tenantId, $key, ['cached' => true]);

        $this->composition->flushForTenant($tenantId);

        $this->assertFalse(Cache::has($key), "Tenant {$tenantId}'s cache key must be flushed.");
    }

    public function test_dispatching_event_flushes_the_affected_tenants_cache(): void
    {
        $tenantId = 102;
        $key = StorefrontCacheKeys::product($tenantId, 'en', 1, 'some-slug');
        $this->seedComposedPage($tenantId, $key, ['cached' => true]);
        $this->assertTrue(Cache::has($key));

        TenantVendorStatusChanged::dispatch(
            tenantVendorId: 1,
            tenantId: $tenantId,
            vendorId: 9,
            status: TenantVendorStatus::SUSPENDED,
            previousStatus: TenantVendorStatus::APPROVED,
        );

        // The contract: the affected tenant's key is gone after the event.
        $this->assertFalse(Cache::has($key));
    }

    public function test_flush_does_not_touch_other_tenants_on_tag_capable_stores(): void
    {
        // The flush is per-tenant on every store: it forgets exactly the
        // keys recorded in that tenant's registry, so another tenant's
        // composed pages survive it.
        $tenantA = 201;
        $tenantB = 202;
        $keyA = StorefrontCacheKeys::home($tenantA, 'en', 1);
        $keyB = StorefrontCacheKeys::home($tenantB, 'en', 1);

        // The tenant prefix must differ — the basis of per-tenant isolation.
        $this->assertNotSame(
            StorefrontCacheKeys::tenantPrefix($tenantA),
            StorefrontCacheKeys::tenantPrefix($tenantB),
        );

        $this->seedComposedPage($tenantA, $keyA, ['a']);
        $this->seedComposedPage($tenantB, $keyB, ['b']);

        $this->composition->flushForTenant($tenantA);

        // keyA is gone (the affected tenant); keyB is untouched.
        $this->assertFalse(Cache::has($keyA));
        $this->assertTrue(Cache::has($keyB));
    }

    /**
     * Cache a composed page the way the service does: the entry plus its
     * record in that tenant's key registry, which is what the flush reads.
     *
     * @param  array<int|string, mixed>  $payload
     */
    private function seedComposedPage(int $tenantId, string $key, array $payload): void
    {
        Cache::put($key, $payload, 60);

        $registry = StorefrontCacheKeys::registry($tenantId);
        $keys = Cache::get($registry, []);
        $keys[] = $key;
        Cache::put($registry, $keys, 120);
    }
}
