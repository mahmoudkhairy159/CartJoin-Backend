<?php

declare(strict_types=1);

namespace Modules\Pricing\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Pricing\App\Contracts\PriceResolverInterface;
use Modules\Pricing\App\DTOs\PriceContext;
use Tests\TestCase;

class PriceResolverCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_for_display_does_not_reuse_or_write_stale_flash_sale_quotes(): void
    {
        $resolver = $this->app->make(PriceResolverInterface::class);

        $ctx = new PriceContext(tenantId: 999, quantity: 1, currency: 'USD');

        $expectedKey = "price:display:{$ctx->tenantId}:1:{$ctx->currency}:guest:1";
        Cache::put($expectedKey, 'stale');
        self::assertSame('0.00', $resolver->forDisplay($ctx, variantId: 1)->base->amount);

        Cache::forget($expectedKey);
        $resolver->forDisplay($ctx, variantId: 1);
        self::assertFalse(Cache::has($expectedKey));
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

}
