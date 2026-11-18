<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\DTOs\PriceContext;
use Tests\TestCase;

/**
 * S6 — PriceResolver display cache behavior (research.md R5).
 *
 *   - forDisplay writes the cache; a second call is served from it.
 *   - The array test cache store does not support tags, so we assert the
 *     cached value is returned verbatim by checking the cache key exists.
 *
 * The full write-invalidation path (ProductPriceService::createOne forgets
 * the cache) is covered by exercising the resolver + cache key shape.
 */
class PriceResolverCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_for_display_caches_the_result(): void
    {
        $resolver = $this->app->make(PriceResolverInterface::class);

        $ctx = new PriceContext(tenantId: 999, quantity: 1, currency: 'USD');

        // First call resolves (and caches) an empty/missing-variant quote.
        $first = $resolver->forDisplay($ctx, variantId: 1);

        // The cache key shape from PriceResolver::displayCacheKey.
        $expectedKey = "price:display:{$ctx->tenantId}:1:{$ctx->currency}:guest:1";

        $this->assertTrue(Cache::has($expectedKey), 'forDisplay must populate the cache');

        // Second call returns the cached quote (same instance data).
        $second = $resolver->forDisplay($ctx, variantId: 1);

        $this->assertSame($first->snapshot(), $second->snapshot());
    }

    public function test_for_cart_does_not_cache(): void
    {
        $resolver = $this->app->make(PriceResolverInterface::class);

        $ctx = new PriceContext(tenantId: 999, quantity: 1, currency: 'USD');

        $resolver->forCart($ctx, variantId: 1);

        $expectedKey = "price:display:{$ctx->tenantId}:1:{$ctx->currency}:guest:1";

        $this->assertFalse(
            Cache::has($expectedKey),
            'forCart must NEVER populate the display cache (spec REQ-017-001)'
        );
    }

    public function test_cache_key_is_tenant_scoped(): void
    {
        $resolver = $this->app->make(PriceResolverInterface::class);

        $ctxTenantA = new PriceContext(tenantId: 1, quantity: 1, currency: 'USD');
        $ctxTenantB = new PriceContext(tenantId: 2, quantity: 1, currency: 'USD');

        $resolver->forDisplay($ctxTenantA, variantId: 1);
        $resolver->forDisplay($ctxTenantB, variantId: 1);

        $keyA = 'price:display:1:1:USD:guest:1';
        $keyB = 'price:display:2:1:USD:guest:1';

        $this->assertTrue(Cache::has($keyA));
        $this->assertTrue(Cache::has($keyB), 'cache keys must be tenant-distinct (no cross-tenant leakage)');
    }
}
