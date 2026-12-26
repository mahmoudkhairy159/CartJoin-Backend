<?php

declare(strict_types=1);

namespace Modules\Cart\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Cart\App\Contracts\CartRecoveryInterface;
use Modules\Cart\App\Contracts\CartServiceInterface;
use Modules\Cart\App\Jobs\DeliverCartRecovery;
use Modules\Cart\App\Models\Cart;
use Modules\Cart\App\Models\CartRecoveryWork;
use Modules\Cart\Tests\Concerns\CreatesActiveVariant;
use Modules\Currency\App\Models\Currency;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Models\InventoryLocation;
use Modules\Notification\App\Contracts\CustomerMarketingConsentInterface;
use Modules\Notification\App\Contracts\MarketingTestTransportInterface;
use Modules\Notification\App\Jobs\ExpireMarketingTestPayloads;
use Modules\Notification\App\Services\Transports\MarketingTestTransport;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Subscription\App\Contracts\EntitlementServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class CartRecoveryTest extends TestCase
{
    use CreatesActiveVariant, RefreshDatabase;

    private Tenant $store;

    private User $buyer;

    private Cart $cart;

    protected function setUp(): void
    {
        parent::setUp();
        config(['cart.recovery_enabled' => true, 'cart.recovery_source_is_test' => false, 'notification.marketing_test_enabled' => true]);
        Queue::fake();
        $this->store = Tenant::factory()->create(['is_active' => 1]);
        $this->buyer = User::factory()->create(['tenant_id' => $this->store->id, 'is_guest' => 0, 'is_active' => 1, 'blocked' => 0,
            'phone' => '+201012345678', 'phone_verified_at' => now(), 'deleted_by_user_at' => null]);
        $this->scope($this->store);
        DB::table('tenant_customers')->insertOrIgnore(['tenant_id' => $this->store->id, 'user_id' => $this->buyer->id, 'is_active' => 1, 'blocked' => 0]);
        $currency = Currency::create(['code' => 'EGP', 'name' => 'Egyptian pound', 'symbol' => 'EGP', 'exchange_rate' => '1', 'is_active' => 1]);
        $this->cart = Cart::create(['tenant_id' => $this->store->id, 'user_id' => $this->buyer->id, 'currency_id' => $currency->id, 'expires_at' => now()->addDays(7)]);
        $variant = $this->createActiveVariant((int) $this->store->id);
        $variant->product->forceFill(['published_at' => now()->subMinute()])->save();
        $inventory = app(InventoryServiceInterface::class);
        $location = $inventory->getDefaultLocation((int) $this->store->id);
        $inventory->getOrCreateBalance((int) $variant->id, (int) $location->id, (int) $this->store->id)->update(['on_hand' => 10]);
        $this->cart->items()->create(['tenant_id' => $this->store->id, 'variant_id' => $variant->id, 'quantity' => 2, 'unit_price' => '19.99', 'line_total' => '39.98']);
        app(CustomerMarketingConsentInterface::class)->set($this->buyer->id, 'cart_recovery', 'sms', true);
        $this->actingAs($this->buyer, 'user-api');
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function scope(Tenant $store): void
    {
        app(TenantContextInterface::class)->initialize($store, Surface::CUSTOMER, Origin::STOREFRONT_ADDRESS);
    }

    private function recovery(): CartRecoveryInterface
    {
        return app(CartRecoveryInterface::class);
    }

    private function scheduled(): CartRecoveryWork
    {
        $this->recovery()->observeAction((int) $this->store->id, (int) $this->cart->id, (int) $this->buyer->id);
        $this->travel(61)->minutes();
        $this->recovery()->scan((int) $this->store->id);

        return CartRecoveryWork::query()->latest('id')->firstOrFail();
    }

    private function deliver(CartRecoveryWork $work): void
    {
        $this->recovery()->deliver((int) $this->store->id, (int) $work->id);
    }

    public function test_new_actions_only_read_and_recalculation_do_not_create_activity(): void
    {
        app(CartServiceInterface::class)->list($this->cart);
        self::assertNull($this->cart->fresh()->buyer_action_at);
        $this->recovery()->scan((int) $this->store->id);
        self::assertSame(0, CartRecoveryWork::count());
        app(CartServiceInterface::class)->removeCoupon($this->cart);
        self::assertSame(1, $this->cart->fresh()->buyer_action_revision);
        $first = $this->cart->fresh()->buyer_action_at;
        $this->travel(2)->minutes();
        app(CartServiceInterface::class)->list($this->cart);
        self::assertTrue($this->cart->fresh()->buyer_action_at->equalTo($first));
    }

    public function test_test_acceptance_is_durable_idempotent_encrypted_and_not_external_delivery(): void
    {
        $work = $this->scheduled();
        $this->deliver($work);
        $this->deliver($work);
        $this->recovery()->scan((int) $this->store->id);
        self::assertSame(1, CartRecoveryWork::count());
        self::assertSame(2, (int) $work->fresh()->status);
        self::assertSame(1, (int) $work->fresh()->attempts);
        self::assertSame(1, DB::table('marketing_test_acceptances')->count());
        self::assertStringNotContainsString($this->buyer->phone, DB::table('marketing_test_acceptances')->value('encrypted_payload'));
        self::assertSame(1, DB::table('cart_recovery_actions')->count());
    }

    public function test_real_quantity_and_remove_mutations_record_one_action_each(): void
    {
        $service = app(CartServiceInterface::class);
        $item = $this->cart->items()->firstOrFail();
        $service->updateItem($item, 3);
        self::assertSame(3, (int) $item->fresh()->quantity);
        self::assertSame(1, $this->cart->fresh()->buyer_action_revision);
        $service->updateItem($item, 0);
        self::assertSame(0, $this->cart->items()->count());
        self::assertSame(2, $this->cart->fresh()->buyer_action_revision);
    }

    public function test_consent_withdrawal_between_enqueue_and_worker_suppresses(): void
    {
        $work = $this->scheduled();
        app(CustomerMarketingConsentInterface::class)->set($this->buyer->id, 'cart_recovery', 'sms', false);
        $this->deliver($work);
        self::assertSame(9, (int) $work->fresh()->reason_code);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
    }

    public function test_purchase_after_enqueue_is_suppression_even_if_unpaid_or_cancelled(): void
    {
        $work = $this->scheduled();
        DB::table('orders')->insert(['tenant_id' => $this->store->id, 'user_id' => $this->buyer->id,
            'currency_id' => $this->cart->currency_id, 'order_number' => 'RECOVERY-PURCHASE', 'payable_total' => '39.98', 'created_at' => now(), 'status' => 'cancelled']);
        $this->deliver($work);
        self::assertSame(13, (int) $work->fresh()->reason_code);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
    }

    public function test_cart_and_contact_changes_reject_stale_source_facts(): void
    {
        $work = $this->scheduled();
        $this->cart->items()->update(['quantity' => 3]);
        $this->deliver($work);
        self::assertSame(4, (int) $work->fresh()->reason_code);
        $next = $this->scheduled();
        DB::table('users')->where('id', $this->buyer->id)->update(['phone' => '+201012345679']);
        $this->deliver($next);
        self::assertSame(12, (int) $next->fresh()->reason_code);
    }

    public function test_generic_verified_at_is_not_explicit_contact_proof(): void
    {
        $work = $this->scheduled();
        DB::table('users')->where('id', $this->buyer->id)->update(['phone_verified_at' => null, 'verified_at' => now()]);
        $this->deliver($work);
        self::assertSame(11, (int) $work->fresh()->reason_code);
    }

    public function test_test_source_and_expired_deadline_cannot_be_retried_into_acceptance(): void
    {
        config(['cart.recovery_source_is_test' => true]);
        $work = $this->scheduled();
        $this->deliver($work);
        self::assertSame(2, (int) $work->fresh()->reason_code);
        $next = $this->scheduled();
        $this->travel(25)->hours();
        $this->deliver($next);
        self::assertSame(5, (int) $next->fresh()->status);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
    }

    public function test_local_relationship_block_suppresses_without_changing_global_signup_attribution(): void
    {
        $work = $this->scheduled();
        DB::table('tenant_customers')->where('tenant_id', $this->store->id)->update(['blocked' => 1]);
        $this->deliver($work);
        self::assertSame(8, (int) $work->fresh()->reason_code);
        self::assertSame((int) $this->store->id, (int) $this->buyer->fresh()->tenant_id);
    }

    public function test_delivery_error_has_bounded_retry_and_reasoned_operator_retry_does_not_reset_budget(): void
    {
        $work = $this->scheduled();
        $transport = \Mockery::mock(MarketingTestTransportInterface::class);
        $transport->shouldReceive('available')->andReturn(true);
        $transport->shouldReceive('accept')->times(3)->andThrow(new \RuntimeException('Do not persist secret transport detail'));
        $this->app->instance(MarketingTestTransportInterface::class, $transport);
        for ($i = 1; $i <= 3; $i++) {
            $this->deliver($work);
            self::assertSame($i, (int) $work->fresh()->attempts);
            if ($i < 3) {
                $this->recovery()->retry((int) $this->store->id, (int) $work->id, 1, 'Queue checked in local test');
            }
        }
        self::assertSame(4, (int) $work->fresh()->status);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
        self::assertStringNotContainsString('secret transport detail', json_encode(DB::table('cart_recovery_actions')->get()));
        $this->expectException(HttpException::class);
        $this->recovery()->retry((int) $this->store->id, (int) $work->id, 1, 'Cannot reset budget');
    }

    public function test_default_off_and_unavailable_adapter_cannot_accept(): void
    {
        config(['cart.recovery_enabled' => false]);
        $this->recovery()->observeAction((int) $this->store->id, (int) $this->cart->id, (int) $this->buyer->id);
        self::assertNull($this->cart->fresh()->buyer_action_at);
        config(['cart.recovery_enabled' => true]);
        $work = $this->scheduled();
        config(['notification.marketing_test_enabled' => false]);
        $this->deliver($work);
        self::assertSame(15, (int) $work->fresh()->reason_code);
    }

    public function test_dispatch_failure_is_repaired_from_durable_pending_work(): void
    {
        Bus::shouldReceive('dispatch')->once()->andThrow(new \RuntimeException('broker unavailable'));
        $work = $this->scheduled();
        self::assertSame(1, (int) $work->fresh()->status);
        $this->deliver($work);
        self::assertSame(2, (int) $work->fresh()->status);
    }

    public function test_transport_failure_after_insert_rolls_back_acceptance_and_queue_contains_ids_only(): void
    {
        $work = $this->scheduled();
        $transport = \Mockery::mock(MarketingTestTransportInterface::class);
        $transport->shouldReceive('available')->andReturn(true);
        $transport->shouldReceive('accept')->once()->andReturnUsing(function (...$args): bool {
            app(MarketingTestTransport::class)->accept(...$args);
            throw new \RuntimeException('Injected post-insert failure');
        });
        $this->app->instance(MarketingTestTransportInterface::class, $transport);
        $this->deliver($work);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
        self::assertSame(6, (int) $work->fresh()->status);
        self::assertNull($work->fresh()->accepted_test_at);
        self::assertSame(1, (int) $work->fresh()->attempts);
        self::assertStringNotContainsString($this->buyer->phone, serialize(new DeliverCartRecovery((int) $this->store->id, (int) $work->id)));
    }

    public function test_suspended_billing_and_store_maintenance_suppress_recovery(): void
    {
        $work = $this->scheduled();
        $entitlements = \Mockery::mock(EntitlementServiceInterface::class);
        $entitlements->shouldReceive('canStartSales')->andReturn(false);
        $this->app->instance(EntitlementServiceInterface::class, $entitlements);
        $this->deliver($work);
        self::assertSame(18, (int) $work->fresh()->reason_code);
        $entitlements->shouldReceive('canStartSales')->andReturn(true);
        // Test maintenance separately with a fresh container binding.
        $this->app->forgetInstance(EntitlementServiceInterface::class);
        app(StorefrontSettingsServiceInterface::class)->get((int) $this->store->id);
        DB::table('storefront_settings')->where('tenant_id', $this->store->id)->update(['maintenance_mode' => 1]);
        $next = $this->scheduled();
        $this->deliver($next);
        self::assertSame(18, (int) $next->fresh()->reason_code);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
    }

    public function test_out_of_stock_or_revoked_vendor_offer_is_not_promoted(): void
    {
        $work = $this->scheduled();
        DB::table('inventory_balances')->where('tenant_id', $this->store->id)->update(['on_hand' => 0]);
        $this->deliver($work);
        self::assertSame(19, (int) $work->fresh()->reason_code);
        DB::table('inventory_balances')->where('tenant_id', $this->store->id)->update(['on_hand' => 10]);
        $vendor = Vendor::factory()->create();
        $this->cart->items()->firstOrFail()->variant->product->forceFill(['vendor_id' => $vendor->id])->save();
        $next = $this->scheduled();
        $this->deliver($next);
        self::assertSame(19, (int) $next->fresh()->reason_code);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
    }

    public function test_payload_expiry_preserves_dedup_tombstone_and_uses_buyer_language(): void
    {
        DB::table('users')->where('id', $this->buyer->id)->update(['preferable_language' => 2]);
        $work = $this->scheduled();
        $this->deliver($work);
        $payload = json_decode(Crypt::decryptString(DB::table('marketing_test_acceptances')->value('encrypted_payload')), true);
        self::assertSame('ar', $payload['language']);
        self::assertSame('en', app()->getLocale());
        $this->travel(25)->hours();
        (new ExpireMarketingTestPayloads)->handle();
        self::assertNull(DB::table('marketing_test_acceptances')->value('encrypted_payload'));
        self::assertSame(1, DB::table('marketing_test_acceptances')->count());
        $this->deliver($work);
        self::assertSame(1, DB::table('marketing_test_acceptances')->count());
    }

    private function extraStockLocation(string $code, int $onHand): int
    {
        $location = InventoryLocation::create(['tenant_id' => $this->store->id, 'code' => $code,
            'type' => 1, 'is_active' => 1, 'en' => ['name' => $code]]);
        $variantId = (int) $this->cart->items()->firstOrFail()->variant_id;
        app(InventoryServiceInterface::class)->getOrCreateBalance($variantId, (int) $location->id, (int) $this->store->id)->update(['on_hand' => $onHand]);

        return (int) $location->id;
    }

    public function test_inactive_or_secondary_stock_cannot_promote_a_cart_with_zero_checkout_stock(): void
    {
        DB::table('inventory_locations')->where('tenant_id', $this->store->id)->update(['is_active' => 0]);
        // The first retained balance remains positive but its location is inactive.
        $this->extraStockLocation('actual-checkout-empty', 0);
        $this->extraStockLocation('secondary-positive', 100);
        $work = $this->scheduled();
        $this->deliver($work);
        self::assertSame(19, (int) $work->fresh()->reason_code);
        self::assertSame(0, DB::table('marketing_test_acceptances')->count());
    }

    public function test_positive_checkout_stock_is_eligible_even_when_first_inactive_balance_is_empty(): void
    {
        DB::table('inventory_locations')->where('tenant_id', $this->store->id)->update(['is_active' => 0]);
        DB::table('inventory_balances')->where('tenant_id', $this->store->id)->update(['on_hand' => 0]);
        $this->extraStockLocation('actual-checkout-positive', 10);
        $this->extraStockLocation('secondary-empty', 0);
        $work = $this->scheduled();
        $this->deliver($work);
        self::assertSame(2, (int) $work->fresh()->status);
        self::assertSame(1, DB::table('marketing_test_acceptances')->count());
    }

    public function test_reminder_with_no_active_checkout_location_does_not_create_location_or_balance(): void
    {
        DB::table('inventory_locations')->where('tenant_id', $this->store->id)->update(['is_active' => 0]);
        $beforeLocations = DB::table('inventory_locations')->count();
        $beforeBalances = DB::table('inventory_balances')->count();
        $work = $this->scheduled();
        $this->deliver($work);
        self::assertSame(19, (int) $work->fresh()->reason_code);
        self::assertSame($beforeLocations, DB::table('inventory_locations')->count());
        self::assertSame($beforeBalances, DB::table('inventory_balances')->count());
    }

    public function test_source_facts_are_immutable_and_production_rejects_test_adapter(): void
    {
        $work = $this->scheduled();
        $originalEnvironment = $this->app['env'];
        $this->app['env'] = 'production';
        try {
            self::assertFalse(app(MarketingTestTransportInterface::class)->available());
        } finally {
            $this->app['env'] = $originalEnvironment;
        }
        $this->expectException(\DomainException::class);
        $work->forceFill(['deadline_at' => now()->addDays(7)])->save();
    }

    public function test_cart_query_recovery_pagination_is_bounded_and_preserves_the_flat_envelope(): void
    {
        $work = $this->scheduled();
        $row = $work->replicate()->getAttributes();
        $rows = [];
        for ($i = 1; $i <= 100; $i++) {
            $rows[] = [...$row, 'action_revision' => $work->action_revision + $i];
        }
        DB::table('cart_recovery_work')->insert($rows);

        $url = '/api/tenant/v1/cart-recovery';
        $invalid = '?perPage[]=20&page=0';
        $this->getJson($url.$invalid)->assertUnauthorized();
        $role = TenantRole::create(['tenant_id' => $this->store->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $staff = TenantAdmin::factory()->create(['tenant_id' => $this->store->id, 'role_id' => $role->id]);
        $this->actingAs($staff, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->store->id);
        $this->getJson($url.$invalid)->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page'])
            ->assertJsonPath('success', false)->assertJsonPath('statusCode', 422);
        $this->getJson($url.'?per_page=0&page[]=1')->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->getJson($url)->assertOk()->assertJsonCount(20, 'data.items')->assertJsonPath('data.total', 101)
            ->assertJsonPath('data.current_page', 1)->assertJsonPath('data.last_page', 6)
            ->assertJsonPath('data.enabled', true)->assertJsonPath('data.test_adapter_only', true)
            ->assertJsonMissingPath('data.pagination');
        $this->getJson($url.'?perPage=500&page=2&tenant_id=999')->assertOk()->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.current_page', 2)->assertJsonPath('data.last_page', 2)
            ->assertJsonPath('data.items.0.id', $work->id);
    }

    public function test_operator_api_auth_permission_validation_and_wrong_tenant_404(): void
    {
        $work = $this->scheduled();
        $this->getJson('/api/tenant/v1/cart-recovery')->assertUnauthorized();
        $staff = TenantAdmin::factory()->create(['tenant_id' => $this->store->id]);
        $this->actingAs($staff, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->store->id);
        $this->getJson('/api/tenant/v1/cart-recovery')->assertForbidden();
        $role = TenantRole::create(['tenant_id' => $this->store->id, 'permission_type' => 1]);
        $authorized = TenantAdmin::factory()->create(['tenant_id' => $this->store->id, 'role_id' => $role->id]);
        $this->actingAs($authorized, 'tenant-api');
        $this->getJson('/api/tenant/v1/cart-recovery')->assertOk()->assertJsonPath('data.test_adapter_only', true);
        $this->postJson('/api/tenant/v1/cart-recovery/'.$work->id.'/retry', ['reason' => '', 'tenant_id' => 99])->assertUnprocessable();
        $other = Tenant::factory()->create();
        $this->scope($other);
        $otherRole = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => 1]);
        $otherStaff = TenantAdmin::factory()->create(['tenant_id' => $other->id, 'role_id' => $otherRole->id]);
        $this->actingAs($otherStaff, 'tenant-api')->withHeader('X-Tenant-ID', (string) $other->id);
        $this->postJson('/api/tenant/v1/cart-recovery/'.$work->id.'/retry', ['reason' => 'Wrong tenant must not reveal work'])->assertNotFound();
    }

    public function test_cart_adapter_only_acknowledges_its_own_delivery_kind_and_valid_keys(): void
    {
        $tenant = (int) $this->store->id;
        $transport = app(MarketingTestTransportInterface::class);
        $key = hash('sha256', 'receipt-key');
        $accept = fn (string $id) => $transport->accept($tenant, $id, $this->buyer->phone, 'en');
        $this->assertTrue($accept($key));
        $this->assertTrue($accept($key));
        $this->assertDatabaseCount('marketing_test_acceptances', 1);
        DB::table('marketing_test_acceptances')->where('tenant_id', $tenant)->where('delivery_key', $key)
            ->update(['channel' => 4, 'encrypted_payload' => null]);
        $this->assertFalse($accept($key));
        $this->assertFalse($accept('invalid'));
        $this->assertDatabaseCount('marketing_test_acceptances', 1);
    }
}
