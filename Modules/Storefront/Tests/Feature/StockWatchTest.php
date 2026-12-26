<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Cart\Tests\Concerns\CreatesActiveVariant;
use Modules\Currency\App\Models\Currency;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Storefront\App\Contracts\StockWatchServiceInterface;
use Modules\Storefront\App\Contracts\StorefrontCompositionServiceInterface;
use Modules\Storefront\App\Models\StockWatch;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class StockWatchTest extends TestCase
{
    use CreatesActiveVariant, RefreshDatabase;

    public function test_facets_match_checkout_inventory_and_currency_and_exclude_other_stores(): void
    {
        config(['cart.default_currency' => 'USD']);
        $currency = Currency::class;
        $currency::create(['code' => 'USD', 'name' => 'Dollar', 'symbol' => '$', 'exchange_rate' => '1.00', 'is_active' => 1]);
        $egp = $currency::create(['code' => 'EGP', 'name' => 'Pound', 'symbol' => 'EGP', 'exchange_rate' => '50.00', 'is_active' => 1]);
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $variant = $this->createActiveVariant($tenant->id);
        $variant->product->forceFill(['published_at' => now()->subMinute()])->save();
        $foreign = $this->createActiveVariant($other->id);
        $foreign->product->forceFill(['published_at' => now()->subMinute()])->save();
        $stock = app(InventoryServiceInterface::class);
        $stock->getOrCreateBalance($variant->id, $stock->getDefaultLocation($tenant->id)->id, $tenant->id)->update(['on_hand' => 2]);
        DB::table('product_rating_summaries')->insert([
            'tenant_id' => $tenant->id, 'product_id' => $variant->product_id, 'avg_rating' => '4.50', 'review_count' => 2,
        ]);
        $service = app(StorefrontCompositionServiceInterface::class);
        $facets = $service->facets($tenant->id, ['inStock' => 1, 'minRating' => 4], $egp->id);
        $this->assertSame('999.50', $facets['min_price']);
        $this->assertSame(['score' => 4, 'count' => 1], $facets['ratings'][3]);
        $this->assertSame(['score' => 5, 'count' => 0], $facets['ratings'][4]);
        $listing = $this->getJson('/api/user/v1/storefront/products?minPrice=990&maxPrice=1000&currency_id='.$egp->id, ['X-Tenant-ID' => $tenant->id])->assertOk()->json('data');
        $this->assertSame(1, $listing['pagination']['total']);
        $this->assertSame('EGP', $listing['data'][0]['currency']);
        $this->assertSame('999.50', $listing['data'][0]['variants'][0]['price']);
    }

    public function test_product_details_do_not_expose_a_foreign_variant_with_a_stale_parent(): void
    {
        config(['cart.default_currency' => 'USD']);
        $usd = Currency::create(['code' => 'USD', 'name' => 'Dollar', 'symbol' => '$', 'exchange_rate' => '1.00', 'is_active' => 1]);
        $tenant = Tenant::factory()->create();
        $variant = $this->createActiveVariant($tenant->id);
        $variant->product->forceFill(['slug' => 'owned-product', 'published_at' => now()->subMinute()])->save();
        $other = $this->createActiveVariant(Tenant::factory()->create()->id);
        DB::table('product_variants')->where('id', $other->id)->update(['product_id' => $variant->product_id]);

        $detail = app(StorefrontCompositionServiceInterface::class)->productDetail('owned-product', $tenant->id, 'en', $usd->id);
        self::assertSame([$variant->id], collect($detail['product']['variants'])->pluck('id')->all());
    }

    public function test_refused_stock_watch_write_cannot_leave_a_duplicate_notice_on_retry(): void
    {
        Bus::fake();
        $tenant = Tenant::factory()->create();
        $buyer = User::factory()->create();
        DB::table('tenant_customers')->insert(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        $variant = $this->createActiveVariant($tenant->id);
        $variant->product->forceFill(['published_at' => now()->subMinute()])->save();
        $stock = app(InventoryServiceInterface::class);
        $balance = $stock->getOrCreateBalance($variant->id, $stock->getDefaultLocation($tenant->id)->id, $tenant->id);
        $balance->update(['on_hand' => 0]);
        $service = app(StockWatchServiceInterface::class);
        $service->update($tenant->id, $buyer->id, $variant->id, true);
        $balance->update(['on_hand' => 2]);
        $veto = true;
        StockWatch::deleting(static function () use (&$veto): bool {
            return ! $veto;
        });
        try {
            $tenant->run(fn () => $service->notifyAvailable($tenant->id));
            self::fail('A notice cannot commit with an outstanding stock watch.');
        } catch (\RuntimeException $error) {
            self::assertSame('StockWatch deletion was rejected.', $error->getMessage());
        }
        self::assertTrue($service->watching($tenant->id, $buyer->id, $variant->id));
        $this->assertDatabaseCount('system_notifications', 0);
        $veto = false;
        $tenant->run(fn () => $service->notifyAvailable($tenant->id));
        $tenant->run(fn () => $service->notifyAvailable($tenant->id));
        $this->assertDatabaseCount('system_notifications', 1);
        self::assertFalse($service->watching($tenant->id, $buyer->id, $variant->id));
    }

    public function test_only_subscribed_buyer_is_notified_once_after_stock_returns(): void
    {
        $tenant = Tenant::factory()->create();
        $buyer = User::factory()->create();
        DB::table('tenant_customers')->insert(['tenant_id' => $tenant->id, 'user_id' => $buyer->id]);
        $variant = $this->createActiveVariant($tenant->id);
        $variant->product->forceFill(['published_at' => now()->subMinute()])->save();
        $stock = app(InventoryServiceInterface::class);
        $balance = $stock->getOrCreateBalance($variant->id, $stock->getDefaultLocation($tenant->id)->id, $tenant->id);
        $balance->update(['on_hand' => 0]);
        $this->mock(NotificationServiceInterface::class)->shouldReceive('sendToUser')->once()->withArgs(fn ($user, $title, $message, $channels, $data) => $user->is($buyer) && $channels === ['database'] && $data['_notification_tenant_id'] === $tenant->id);
        $service = app(StockWatchServiceInterface::class);
        $service->update($tenant->id, $buyer->id, $variant->id, true);
        $service->update($tenant->id, $buyer->id, $variant->id, true);
        $service->notifyAvailable($tenant->id);
        $this->assertDatabaseCount('stock_watches', 1);
        foreach ([['blocked' => 1], ['is_active' => 0]] as $suspension) {
            $suspended = User::factory()->create();
            DB::table('tenant_customers')->insert(['tenant_id' => $tenant->id, 'user_id' => $suspended->id]);
            $service->update($tenant->id, $suspended->id, $variant->id, true);
            DB::table('tenant_customers')->where('tenant_id', $tenant->id)->where('user_id', $suspended->id)->update($suspension);
        }
        $this->assertDatabaseCount('stock_watches', 3);
        $balance->update(['on_hand' => 2]);
        $service->notifyAvailable($tenant->id);
        $service->notifyAvailable($tenant->id);
        $this->assertDatabaseCount('stock_watches', 0);
    }
}
