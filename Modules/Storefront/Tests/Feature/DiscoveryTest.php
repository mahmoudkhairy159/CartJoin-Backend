<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Cart\Tests\Concerns\CreatesActiveVariant;
use Modules\Currency\App\Models\Currency;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Storefront\App\Contracts\DiscoveryServiceInterface;
use Modules\Storefront\App\Jobs\ReconcileDiscovery;
use Modules\Storefront\App\Jobs\SweepDiscoveryIndex;
use Modules\Storefront\App\Models\DiscoveryOffer;
use Modules\Storefront\App\Models\DiscoveryStore;
use Modules\Storefront\App\Repositories\DiscoveryRepository;
use Modules\Storefront\App\Support\DiscoveryOrigin;
use Modules\Tenant\App\Enums\TenantDomainStatus;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

final class DiscoveryTest extends TestCase
{
    use CreatesActiveVariant, RefreshDatabase;

    public function test_refused_discovery_decision_does_not_create_an_approval_receipt(): void
    {
        [$tenant, $variant] = $this->fixture();
        $service = app(DiscoveryServiceInterface::class);
        $tenant->run(function () use ($service, $tenant, $variant): void {
            $service->optInStore($tenant->id, ['opted_in' => true, 'storefront_url' => 'https://shop.example.test']);
            $service->optInOffer($tenant->id, $variant->product_id, true);
        });
        DiscoveryOffer::updating(static fn () => false);
        try {
            $this->approve($tenant, $variant->product_id);
            self::fail('The offer was not saved.');
        } catch (\RuntimeException $error) {
            self::assertSame('DiscoveryOffer changes were rejected.', $error->getMessage());
        }
        $this->assertDatabaseMissing('discovery_reviews', ['tenant_id' => $tenant->id, 'product_id' => $variant->product_id]);
        $this->assertDatabaseHas('discovery_reviews', ['tenant_id' => $tenant->id, 'product_id' => null]);
        self::assertSame([], $service->browse()['offers']);
    }

    public function test_refused_discovery_store_change_keeps_the_approved_offer_visible(): void
    {
        [$tenant, $variant] = $this->fixture();
        $this->publish($tenant, $variant->product_id);
        $service = app(DiscoveryServiceInterface::class);
        self::assertCount(1, $service->browse()['offers']);
        DiscoveryStore::updating(static fn () => false);
        try {
            $tenant->run(fn () => $service->optInStore($tenant->id, ['opted_in' => false]));
            self::fail('A refused store change must not withdraw its listings.');
        } catch (\RuntimeException $error) {
            self::assertSame('DiscoveryStore changes were rejected.', $error->getMessage());
        }
        self::assertCount(1, $service->browse()['offers']);
    }

    public function test_public_browse_validates_search_and_continuation_for_both_directories(): void
    {
        foreach (['/api/platform/v1/discovery', '/api/platform/v1/discovery/stores'] as $url) {
            $this->getJson($url.'?cursor=-1&after[]=1&q[]=a&per_page=abc')
                ->assertUnprocessable()->assertJsonPath('statusCode', 422)
                ->assertJsonValidationErrors(['cursor', 'after', 'q', 'per_page']);
            $this->getJson($url.'?cursor=0&per_page=100')->assertOk()
                ->assertJsonPath('data.pagination.per_page', 24)
                ->assertJsonPath('data.pagination.mode', 'cursor');
        }
    }

    public function test_a_store_with_no_featured_products_requires_current_consent_and_domain_approval(): void
    {
        $tenant = Tenant::factory()->create();
        DB::table('tenant_translations')->insert([
            ['tenant_id' => $tenant->id, 'locale' => 'en', 'name' => 'Cedar Studio'],
            ['tenant_id' => $tenant->id, 'locale' => 'ar', 'name' => 'متجر سدر'],
        ]);
        $service = app(DiscoveryServiceInterface::class);
        $tenant->run(fn () => $service->optInStore($tenant->id, ['opted_in' => true, 'storefront_url' => 'https://cedar.example.test/']));
        $directory = '/api/platform/v1/discovery/stores';
        $this->getJson($directory)->assertOk()->assertJsonCount(0, 'data.data');

        $this->approve($tenant);
        $reference = (string) DB::table('discovery_stores')->where('tenant_id', $tenant->id)->value('id');
        $store = $this->getJson($directory)->assertOk()->assertJsonCount(1, 'data.data')->json('data.data.0');
        $this->assertEquals([
            'reference' => $reference, 'shop_url' => 'https://cedar.example.test',
            'name' => ['en' => 'Cedar Studio', 'ar' => 'متجر سدر'],
        ], $store);
        $this->getJson('/api/platform/v1/discovery')->assertOk()->assertJsonCount(0, 'data.data');

        $tenant->run(fn () => $service->optInStore($tenant->id, ['opted_in' => true, 'storefront_url' => 'https://new.example.test']));
        $this->getJson($directory)->assertOk()->assertJsonCount(0, 'data.data');
        $this->approve($tenant);
        $this->getJson($directory)->assertOk()->assertJsonPath('data.data.0.reference', $reference)->assertJsonPath('data.data.0.shop_url', 'https://new.example.test');
        $tenant->run(fn () => $service->optInStore($tenant->id, ['opted_in' => false]));
        $this->getJson($directory)->assertOk()->assertJsonCount(0, 'data.data');
    }

    public function test_store_cursor_progresses_across_unavailable_candidates_independently_of_offers(): void
    {
        $references = [];
        for ($i = 1; $i <= 25; $i++) {
            $tenant = Tenant::factory()->create(['is_active' => $i === 25 ? 1 : 0]);
            DB::table('tenant_translations')->insert(['tenant_id' => $tenant->id, 'locale' => 'ar', 'name' => 'متجر '.$i]);
            $references[] = DB::table('discovery_stores')->insertGetId([
                'tenant_id' => $tenant->id, 'status' => 2, 'opted_in' => 1, 'reviewed_at' => now(),
                'storefront_url' => 'https://shop-'.$i.'.example.test',
            ]);
        }

        $this->getJson('/api/platform/v1/discovery/stores')->assertOk()
            ->assertJsonCount(0, 'data.data')->assertJsonPath('data.pagination.next_cursor', $references[23]);
        $this->getJson('/api/platform/v1/discovery/stores?after='.$references[23])->assertOk()
            ->assertJsonCount(1, 'data.data')->assertJsonPath('data.data.0.reference', (string) $references[24])->assertJsonPath('data.pagination.next_cursor', null);
        $this->getJson('/api/platform/v1/discovery')->assertOk()->assertJsonPath('data.pagination.next_cursor', null);
    }

    public function test_publication_requires_independent_store_and_offer_approval_then_removes_stale_stock_price_and_opt_out_immediately(): void
    {
        [$tenant, $variant, $balance] = $this->fixture();
        $service = app(DiscoveryServiceInterface::class);
        $tenant->run(function () use ($service, $tenant, $variant): void {
            $service->optInStore($tenant->id, ['opted_in' => true, 'storefront_url' => 'https://shop.example.test']);
            $service->optInOffer($tenant->id, $variant->product_id, true);
            $service->reconcile($tenant->id);
        });
        $this->assertSame([], $service->browse()['offers']);
        $this->approve($tenant, $variant->product_id);
        $tenant->run(fn () => $service->reconcile($tenant->id));
        $offer = $this->getJson('/api/platform/v1/discovery')->assertOk()->json('data.data.0');
        $this->assertArrayNotHasKey('price', $offer);
        $this->assertArrayNotHasKey('currency', $offer);
        $this->assertArrayNotHasKey('tenant_id', $offer);
        $this->assertArrayNotHasKey('sku', $offer);
        $variant->update(['price' => '25.00']);
        $this->assertSame([], $service->browse()['offers']);
        $tenant->run(fn () => $service->reconcile($tenant->id));
        $this->assertSame([], $service->browse()['offers']);
        $this->approve($tenant, $variant->product_id);
        $tenant->run(fn () => $service->reconcile($tenant->id));
        $this->assertCount(1, $service->browse()['offers']);
        $balance->update(['on_hand' => 0]);
        $this->assertSame([], $service->browse()['offers']);
        $balance->update(['on_hand' => 2]);
        $tenant->run(fn () => $service->optInStore($tenant->id, ['opted_in' => false]));
        $this->assertSame([], $service->browse()['offers']);
    }

    public function test_suspension_maintenance_rejection_and_new_domain_block_old_index_without_queue(): void
    {
        [$tenant, $variant] = $this->fixture();
        $this->publish($tenant, $variant->product_id);
        $service = app(DiscoveryServiceInterface::class);
        $tenant->update(['is_active' => 0]);
        $this->assertSame([], $service->browse()['offers']);
        $tenant->update(['is_active' => 1]);
        DB::table('storefront_settings')->updateOrInsert(['tenant_id' => $tenant->id], ['maintenance_mode' => 1]);
        $this->assertSame([], $service->browse()['offers']);
        DB::table('storefront_settings')->where('tenant_id', $tenant->id)->update(['maintenance_mode' => 0]);
        $tenant->run(fn () => $service->optInStore($tenant->id, ['opted_in' => true, 'storefront_url' => 'https://changed.example.test']));
        $this->assertSame([], $service->browse()['offers']);
        $tenant->run(fn () => $this->assertSame(1, DiscoveryStore::query()->first()->status));
    }

    public function test_discovery_page_queries_validate_paging_only_after_the_actor_is_allowed(): void
    {
        $purchases = '/api/platform/v1/customer/purchases';
        $this->getJson($purchases.'?page=0')->assertUnauthorized();
        $this->actingAs(User::factory()->create(['is_guest' => 1]), 'user-api')->getJson($purchases.'?page=0')->assertForbidden();
        $this->actingAs(User::factory()->create(), 'user-api')->getJson($purchases.'?page=0&per_page[]=1')
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page']);
        $this->getJson($purchases.'?perPage=200')->assertOk()->assertJsonPath('data.pagination.per_page', 100);
    }

    public function test_discovery_catalog_and_category_pages_are_scoped_and_validated(): void
    {
        [$tenant] = $this->fixture();
        $this->actingAs($this->staff($tenant), 'tenant-api');
        foreach (['discovery', 'discovery/catalog', 'storefront/home-config/categories'] as $path) {
            $url = '/api/tenant/v1/'.$path;
            $this->getJson($url.'?page=0&perPage[]=2')->assertUnprocessable()
                ->assertJsonValidationErrors(['page', 'per_page']);
            $this->getJson($url.'?perPage=7')->assertOk()->assertJsonPath('data.pagination.per_page', 7);
            if ($path !== 'discovery') {
                $this->getJson($url.'?search[]=bad')->assertUnprocessable()->assertJsonValidationErrors('search');
            }
        }
    }

    public function test_discovery_admin_queries_validate_filters_and_settings_store_selector(): void
    {
        $admin = Admin::factory()->superAdmin()->create();
        $this->actingAs($admin, 'admin-api')->getJson('/api/admin/v1/discovery?page=0')->assertUnprocessable()
            ->assertJsonValidationErrors('page');
        $this->getJson('/api/admin/v1/discovery?perPage=7')->assertOk()->assertJsonPath('data.pagination.per_page', 7);
        $settings = '/api/admin/v1/storefront/settings';
        $this->getJson($settings.'?tenant_id[]=1')->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
        $tenant = Tenant::factory()->create();
        $this->getJson($settings.'?tenantId='.$tenant->id)->assertOk();
        $this->getJson($settings.'?tenant_id='.$tenant->id.'&tenantId=0'.$tenant->id)->assertOk();
        $this->getJson($settings.'?tenant_id='.$tenant->id.'&tenantId='.Tenant::factory()->create()->id)
            ->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
        $this->getJson($settings.'?tenant_id='.$tenant->id.'&tenantId[]=1')
            ->assertUnprocessable()->assertJsonValidationErrors('tenant_id');
    }

    public function test_discovery_catalog_preserves_long_text_search(): void
    {
        [$tenant] = $this->fixture();
        $this->actingAs($this->staff($tenant), 'tenant-api')
            ->getJson('/api/tenant/v1/discovery/catalog?search='.str_repeat('a', 110))
            ->assertOk();
    }

    public function test_tenant_routes_enforce_permissions_validation_and_resource_ownership(): void
    {
        [$tenant, $variant] = $this->fixture();
        [$other, $foreign] = $this->fixture();
        $this->getJson('/api/tenant/v1/discovery')->assertUnauthorized();
        $staff = $this->staff($tenant);
        $this->actingAs($staff, 'tenant-api')->putJson('/api/tenant/v1/discovery/store', ['opted_in' => true, 'tenant_id' => $other->id])->assertUnprocessable();
        $this->putJson('/api/tenant/v1/discovery/store', ['opted_in' => true, 'storefront_url' => 'https://user:secret@example.test'])->assertUnprocessable();
        $this->putJson('/api/tenant/v1/discovery/offers/'.$foreign->product_id, ['opted_in' => true])->assertNotFound();
        $this->putJson('/api/tenant/v1/discovery/offers/'.$variant->product_id, ['opted_in' => true])->assertOk();
        $staff->role->update(['permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM]);
        $staff->unsetRelation('role');
        $this->actingAs($staff, 'tenant-api')->getJson('/api/tenant/v1/discovery')->assertForbidden();
    }

    public function test_customer_overview_contains_only_owned_orders_across_shops_even_when_one_shop_is_inactive(): void
    {
        config(['tenancy.enabled' => true]);
        $buyer = User::factory()->create();
        $stranger = User::factory()->create();
        $one = Tenant::factory()->create();
        $two = Tenant::factory()->create(['is_active' => 0]);
        $currency = Currency::create(['code' => 'USD', 'name' => 'Dollar', 'symbol' => '$', 'exchange_rate' => '1.00', 'is_active' => 1]);
        foreach ([[$one, $buyer, 'A'], [$two, $buyer, 'B'], [$one, $stranger, 'PRIVATE']] as [$shop, $user, $number]) {
            DB::table('orders')->insert(['tenant_id' => $shop->id, 'user_id' => $user->id, 'currency_id' => $currency->id, 'order_number' => $number, 'status' => 1, 'payment_status' => 1, 'shipping_status' => 1, 'payable_total' => '10.00', 'notes' => 'private operational note']);
        }
        $this->getJson('/api/platform/v1/customer/purchases')->assertUnauthorized();
        $response = $this->actingAs($buyer, 'user-api')->getJson('/api/platform/v1/customer/purchases?user_id='.$stranger->id.'&tenant_id='.$one->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $response->assertJsonPath('data.pagination.total', 2);
        $this->assertSame(['B', 'A'], array_column($response->json('data.data'), 'reference'));
        $this->assertStringNotContainsString('PRIVATE', $response->getContent());
        foreach (['notes', 'tenant_id', 'user_id', 'idempotency_key', 'address', 'vendor_id'] as $key) {
            $this->assertArrayNotHasKey($key, $response->json('data.data.0'));
        }
        $this->assertSame($buyer->tenant_id, $buyer->fresh()->tenant_id);
    }

    public function test_vendor_consent_is_per_approved_workspace_and_does_not_replace_offer_review(): void
    {
        [$tenant, $variant] = $this->fixture();
        $vendor = Vendor::factory()->create();
        DB::table('products')->where('id', $variant->product_id)->update(['vendor_id' => $vendor->id]);
        DB::table('tenant_settings')->updateOrInsert(['tenant_id' => $tenant->id], ['vendor_marketplace_enabled' => 1]);
        TenantVendor::factory()->create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => 2]);
        $this->publish($tenant, $variant->product_id);
        $service = app(DiscoveryServiceInterface::class);
        $this->assertSame([], $service->browse()['offers']);
        $staff = VendorAdmin::factory()->forVendor($vendor->id)->create();
        $this->actingAs($staff, 'vendor-api')->withHeader('X-Tenant-ID', (string) $tenant->id)->putJson('/api/vendor/v1/discovery/consent', ['opted_in' => true])->assertOk();
        $this->getJson('/api/vendor/v1/discovery?page=0')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson('/api/vendor/v1/discovery?perPage=4')->assertOk()->assertJsonPath('data.pagination.per_page', 4);
        $tenant->run(fn () => $service->reconcile($tenant->id));
        $this->assertCount(1, $service->browse()['offers']);
        DB::table('tenant_vendors')->where('tenant_id', $tenant->id)->where('vendor_id', $vendor->id)->update(['status' => 3]);
        $this->assertSame([], $service->browse()['offers']);
        $this->putJson('/api/vendor/v1/discovery/consent', ['opted_in' => true])->assertNotFound();
        $this->getJson('/api/vendor/v1/discovery?page=0')->assertNotFound();
    }

    public function test_purchase_handoff_requires_a_reviewed_store_origin_and_an_invoice_owned_by_that_buyer_and_store(): void
    {
        config(['tenancy.enabled' => true]);
        $buyer = User::factory()->create();
        $stranger = User::factory()->create();
        $store = Tenant::factory()->create();
        $otherStore = Tenant::factory()->create();
        $currency = Currency::factory()->create();
        $invoice = static fn (Tenant $tenant, User $user, string $number): int => DB::table('invoices')->insertGetId([
            'tenant_id' => $tenant->id, 'user_id' => $user->id, 'currency_id' => $currency->id,
            'invoice_number' => $number, 'subtotal' => '10.00', 'grand_total' => '10.00',
        ]);
        $ownId = $invoice($store, $buyer, 'INV-OWN');
        $wrongOwner = $invoice($store, $stranger, 'INV-WRONG-OWNER');
        $wrongStore = $invoice($otherStore, $buyer, 'INV-WRONG-STORE');
        foreach ([['OWN', $store, $ownId], ['WRONG-OWNER', $store, $wrongOwner], ['WRONG-STORE', $store, $wrongStore], ['UNAPPROVED', $otherStore, $wrongStore]] as [$ref, $tenant, $invoiceId]) {
            DB::table('orders')->insert([
                'tenant_id' => $tenant->id, 'user_id' => $buyer->id, 'currency_id' => $currency->id, 'invoice_id' => $invoiceId,
                'order_number' => $ref, 'status' => 1, 'payment_status' => 1, 'shipping_status' => 1, 'payable_total' => '10.00',
            ]);
        }
        $origin = 'https://approved-store.example.test';
        $service = app(DiscoveryServiceInterface::class);
        $store->run(fn () => $service->optInStore($store->id, ['opted_in' => true, 'storefront_url' => $origin]));
        $this->approve($store);
        $otherStore->run(fn () => $service->optInStore($otherStore->id, ['opted_in' => true, 'storefront_url' => 'https://pending.example.test']));

        $rows = collect($this->actingAs($buyer, 'user-api')->getJson('/api/platform/v1/customer/purchases')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('data.data'))->keyBy('reference');
        $this->assertSame($origin, $rows['OWN']['storefront_origin']);
        $this->assertSame($ownId, $rows['OWN']['invoice_id']);
        $this->assertNull($rows['WRONG-OWNER']['invoice_id']);
        $this->assertNull($rows['WRONG-STORE']['invoice_id']);
        $this->assertArrayNotHasKey('invoice_id', $rows['UNAPPROVED']);
        $this->assertArrayNotHasKey('storefront_origin', $rows['UNAPPROVED']);
    }

    public function test_customer_purchase_domains_are_resolved_once_per_page_and_match_each_store(): void
    {
        $buyer = User::factory()->create();
        $currency = Currency::factory()->create();
        foreach (range(1, 8) as $i) {
            $store = Tenant::factory()->create();
            $host = 'store-'.$i.'.example.test';
            DB::table('tenant_translations')->insert([
                ['tenant_id' => $store->id, 'locale' => 'en', 'name' => 'Shop '.$i],
                ['tenant_id' => $store->id, 'locale' => 'ar', 'name' => 'متجر '.$i],
            ]);
            DB::table('tenant_domains')->insert([
                'tenant_id' => $store->id, 'hostname' => $host, 'verified_hostname' => $host,
                'verification_token' => str_repeat('x', 48), 'primary_tenant_id' => $store->id,
                'status' => TenantDomainStatus::VERIFIED->value,
            ]);
            DB::table('orders')->insert([
                'tenant_id' => $store->id, 'user_id' => $buyer->id, 'currency_id' => $currency->id,
                'order_number' => 'ORDER-'.$i, 'status' => 1, 'payment_status' => 1, 'shipping_status' => 1, 'payable_total' => '10.00',
            ]);
        }
        $this->actingAs($buyer, 'user-api');
        foreach (['en', 'ar'] as $language) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $response = $this->getJson('/api/platform/v1/customer/purchases', ['Accept-Language' => $language])
                ->assertOk()->assertJsonCount(8, 'data.data');
            DB::disableQueryLog();
            foreach (range(8, 1) as $row => $i) {
                $response->assertJsonPath("data.data.$row.storefront_origin", 'https://store-'.$i.'.example.test')
                    ->assertJsonPath("data.data.$row.store.$language", ($language === 'ar' ? 'متجر ' : 'Shop ').$i);
            }
            $queries = collect(DB::getQueryLog())->pluck('query');
            $this->assertCount(1, $queries->filter(fn (string $sql) => str_contains($sql, 'tenant_domains')));
            $this->assertFalse($queries->contains(fn (string $sql) => str_contains($sql, 'discovery_stores')));
        }
    }

    public function test_checkout_returns_use_verified_tenant_origin_without_discovery_opt_in(): void
    {
        $store = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $service = app(DiscoveryServiceInterface::class);
        DB::table('tenant_domains')->insert([
            'tenant_id' => $other->id,
            'hostname' => 'other-store.example.test',
            'verified_hostname' => 'other-store.example.test',
            'verification_token' => str_repeat('a', 48),
            'status' => TenantDomainStatus::VERIFIED->value,
            'primary_tenant_id' => $other->id,
        ]);
        $this->assertNull($service->storefrontOrigin($store->id));

        DB::table('tenant_domains')->insert([
            'tenant_id' => $store->id,
            'hostname' => 'verified-store.example.test',
            'verified_hostname' => 'verified-store.example.test',
            'verification_token' => str_repeat('b', 48),
            'status' => TenantDomainStatus::VERIFIED->value,
            'primary_tenant_id' => $store->id,
        ]);
        $this->assertSame('https://verified-store.example.test', $service->storefrontOrigin($store->id));
        $this->assertSame([], $service->browseStores()['stores']);
    }

    public function test_revision_bound_review_and_immutable_receipts_and_sweep_cannot_republish_withdrawn_offer(): void
    {
        [$tenant, $variant] = $this->fixture();
        $this->publish($tenant, $variant->product_id);
        $this->assertDatabaseCount('discovery_reviews', 2);
        $adminId = (int) DB::table('admins')->value('id');
        $service = app(DiscoveryServiceInterface::class);
        $revision = (int) DB::table('discovery_stores')->where('tenant_id', $tenant->id)->value('revision');
        $tenant->run(fn () => $service->optInStore($tenant->id, ['opted_in' => true, 'storefront_url' => 'https://new.example.test']));
        $this->withToken(auth('admin-api')->login(Admin::find($adminId)))->putJson('/api/admin/v1/discovery/stores/'.$tenant->id, ['approved' => true, 'notes' => 'Reviewed the earlier domain.', 'revision' => $revision])->assertStatus(409);
        $this->assertDatabaseCount('discovery_reviews', 2);
        $tenant->run(function () use ($service, $tenant, $variant): void {
            $service->optInOffer($tenant->id, $variant->product_id, false);
            (new ReconcileDiscovery($tenant->id))->handle($service);
            (new ReconcileDiscovery($tenant->id))->handle($service);
        });
        $this->assertSame([], $service->browse()['offers']);
        $tenant->update(['is_active' => 0]);
        (new SweepDiscoveryIndex)->handle($service);
        $this->assertNull(DB::table('discovery_offers')->value('public_payload'));
        $this->assertSame('tenant_inactive', DB::table('discovery_offers')->value('sync_error'));
    }

    public function test_platform_reviewer_routes_require_explicit_permission_and_review_payload(): void
    {
        $this->getJson('/api/admin/v1/discovery')->assertUnauthorized();
        [$tenant, $variant] = $this->fixture();
        $this->publish($tenant, $variant->product_id);
        $admin = Admin::query()->first();
        $this->withToken(auth('admin-api')->login($admin))->getJson('/api/admin/v1/discovery')->assertOk()->assertJsonCount(1, 'data.stores');
        $this->putJson('/api/admin/v1/discovery/stores/'.$tenant->id, ['approved' => false])->assertUnprocessable();
        $unlisted = Tenant::factory()->create();
        $this->putJson('/api/admin/v1/discovery/stores/'.$unlisted->id, [
            'approved' => false, 'revision' => 1, 'notes' => 'Store was never submitted.',
        ])->assertNotFound();
        $this->assertDatabaseMissing('discovery_stores', ['tenant_id' => $unlisted->id]);
        $this->assertDatabaseMissing('discovery_reviews', ['tenant_id' => $unlisted->id]);
        $admin->role->update(['permission_type' => Role::PERMISSION_TYPE_CUSTOM, 'permissions' => []]);
        $admin->unsetRelation('role');
        $this->actingAs($admin, 'admin-api')->getJson('/api/admin/v1/discovery')->assertForbidden();
    }

    public function test_material_content_changes_require_fresh_review_and_a_stale_review_cannot_approve_changed_source(): void
    {
        [$tenant, $variant] = $this->fixture();
        $this->publish($tenant, $variant->product_id);
        $service = app(DiscoveryServiceInterface::class);
        $oldHash = app(DiscoveryRepository::class)->sourceHash($tenant->id, $variant->product_id);
        DB::table('product_translations')->where('product_id', $variant->product_id)->where('locale', 'en')->update(['name' => 'A materially different title']);
        $tenant->run(fn () => $service->reconcile($tenant->id));
        $this->assertSame([], $service->browse()['offers']);
        $admin = Admin::query()->first();
        $revision = (int) DB::table('discovery_offers')->where('tenant_id', $tenant->id)->value('revision');
        $this->withToken(auth('admin-api')->login($admin))->putJson('/api/admin/v1/discovery/stores/'.$tenant->id.'/offers/'.$variant->product_id, ['approved' => true, 'notes' => 'I reviewed the earlier content.', 'revision' => $revision, 'source_hash' => $oldHash])->assertStatus(409);
        $this->approve($tenant, $variant->product_id);
        $tenant->run(fn () => $service->reconcile($tenant->id));
        $this->assertSame('A materially different title', $service->browse()['offers'][0]['name']['en']);
    }

    public function test_native_json_key_reordering_does_not_hide_an_eligible_offer_but_changed_values_do(): void
    {
        [$tenant, $variant] = $this->fixture();
        $this->publish($tenant, $variant->product_id);
        $row = DB::table('discovery_offers')->where('tenant_id', $tenant->id)->first();
        $payload = json_decode($row->public_payload, true, 512, JSON_THROW_ON_ERROR);
        foreach ($payload as $key => $value) {
            if (is_array($value)) {
                $payload[$key] = array_reverse($value, true);
            }
        }
        $payload = array_reverse($payload, true);
        DB::table('discovery_offers')->where('id', $row->id)->update(['public_payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);
        $this->assertCount(1, app(DiscoveryServiceInterface::class)->browse()['offers']);
        $payload['shop_url'] = 'https://different.example.test';
        DB::table('discovery_offers')->where('id', $row->id)->update(['public_payload' => json_encode($payload, JSON_THROW_ON_ERROR)]);
        $this->assertSame([], app(DiscoveryServiceInterface::class)->browse()['offers']);
    }

    public function test_approved_upload_is_visible_after_its_signed_url_and_request_locale_change(): void
    {
        Storage::fake('s3')->buildTemporaryUrlsUsing(fn (string $path, \DateTimeInterface $expiration): string => 'https://media.example.test/'.$path.'?expiry='.$expiration->getTimestamp());
        [$tenant, $variant] = $this->fixture();
        DB::table('products')->where('id', $variant->product_id)->update(['slug' => null, 'image' => 'products/discovery.jpg']);
        DB::table('product_translations')->insert(['product_id' => $variant->product_id, 'locale' => 'ar', 'name' => 'إِضَاءَة', 'slug' => 'arabic-light']);
        $this->publish($tenant, $variant->product_id);

        $api = '/api/platform/v1/discovery?q='.rawurlencode('اضاءة');
        $before = $this->withHeader('Accept-Language', 'en')->getJson($api)->assertOk()->assertJsonCount(1, 'data.data');
        $this->travel(2)->minutes();
        $after = $this->withHeader('Accept-Language', 'ar')->getJson($api)->assertOk()->assertJsonCount(1, 'data.data');

        self::assertSame($before->json('data.data.0.product_path'), $after->json('data.data.0.product_path'));
        self::assertNotSame($before->json('data.data.0.image'), $after->json('data.data.0.image'));
    }

    public function test_http_loopback_demo_origin_is_local_only_and_cannot_be_emitted_after_environment_changes(): void
    {
        [$tenant, $variant] = $this->fixture();
        DB::table('tenant_translations')->updateOrInsert(['tenant_id' => $tenant->id, 'locale' => 'en'], ['name' => 'Local approved store']);
        $staff = $this->staff($tenant);
        $this->actingAs($staff, 'tenant-api')->putJson('/api/tenant/v1/discovery/store', ['opted_in' => true, 'storefront_url' => 'http://localhost:4300'])->assertOk();
        $service = app(DiscoveryServiceInterface::class);
        $tenant->run(fn () => $service->optInOffer($tenant->id, $variant->product_id, true));
        $this->approve($tenant, $variant->product_id);
        $tenant->run(fn () => $service->reconcile($tenant->id));
        $this->assertSame('http://localhost:4300', $service->browse()['offers'][0]['shop_url']);
        $this->assertSame('http://localhost:4300', $service->browseStores()['stores'][0]['shop_url']);
        foreach (['http://shop.example.test', 'http://localhost.evil.test', 'http://shop.localhost', 'http://127.0.0.2', 'http://localhost:4300/path', 'http://localhost:4300?token=secret', 'http://user:secret@localhost:4300'] as $origin) {
            $this->assertFalse(DiscoveryOrigin::allows($origin));
        }
        foreach (['https://127.1', 'https://2130706433', 'https://0x7f000001', 'https://127.0.0.2', 'https://10.0.0.1', 'https://[::ffff:127.0.0.1]', 'https://[::ffff:7f00:1]'] as $origin) {
            $this->assertFalse(DiscoveryOrigin::allows($origin));
        }
        $this->app['env'] = 'production';
        $this->putJson('/api/tenant/v1/discovery/store', ['opted_in' => true, 'storefront_url' => 'http://localhost:4300'])->assertUnprocessable();
        $this->assertSame([], $service->browse()['offers']);
        $this->assertSame([], $service->browseStores()['stores']);
        $this->assertFalse(DiscoveryOrigin::allows('https://localhost:4300'));
        $this->assertTrue(DiscoveryOrigin::allows('https://shop.example.test'));
    }

    public function test_a_guest_token_cannot_open_the_central_registered_customer_summary(): void
    {
        $guest = User::factory()->create(['is_guest' => 1, 'is_active' => 1, 'blocked' => 0]);
        $this->actingAs($guest, 'user-api')->getJson('/api/platform/v1/customer/purchases')->assertForbidden();
    }

    public function test_a_rejected_store_renewing_the_same_origin_returns_to_pending_and_requires_fresh_review(): void
    {
        [$tenant, $variant] = $this->fixture();
        DB::table('tenant_translations')->insert([
            ['tenant_id' => $tenant->id, 'locale' => 'en', 'name' => 'Cedar Studio'],
            ['tenant_id' => $tenant->id, 'locale' => 'ar', 'name' => 'متجر سدر'],
        ]);
        $this->publish($tenant, $variant->product_id);
        $staff = $this->staff($tenant);
        $admin = Admin::query()->first();
        $storeUrl = 'https://shop.example.test';
        $directory = '/api/platform/v1/discovery/stores';
        $offers = '/api/platform/v1/discovery';
        $renew = fn () => $this->actingAs($staff, 'tenant-api')->putJson('/api/tenant/v1/discovery/store', ['opted_in' => true, 'storefront_url' => $storeUrl])->assertOk();
        $review = fn (bool $approved, int $revision, string $notes) => $this->withToken(auth('admin-api')->login($admin))
            ->putJson('/api/admin/v1/discovery/stores/'.$tenant->id, ['approved' => $approved, 'notes' => $notes, 'revision' => $revision]);
        $storeRow = fn (): ?object => DB::table('discovery_stores')->where('tenant_id', $tenant->id)->first();

        $rejectedRevision = (int) $storeRow()->revision;
        $review(false, $rejectedRevision, 'Origin verification failed.')->assertOk();
        $rejected = $storeRow();
        $this->assertSame(3, (int) $rejected->status);
        $this->assertSame($rejectedRevision + 1, (int) $rejected->revision);
        $this->assertNotNull($rejected->review_notes);
        $review(true, $rejectedRevision, 'Approving a previously loaded copy.')->assertStatus(409);
        $this->getJson($directory)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson($offers)->assertOk()->assertJsonCount(0, 'data.data');

        // Renewed merchant opt-in on the SAME origin must re-open review instead of being swallowed.
        $renew();
        $pending = $storeRow();
        $this->assertSame(1, (int) $pending->status);
        $pendingRevision = $rejectedRevision + 2;
        $this->assertSame($pendingRevision, (int) $pending->revision);
        $this->assertNull($pending->review_notes);
        $this->assertNull($pending->reviewed_by);
        $this->assertNull($pending->reviewed_at);
        $this->assertNull(DB::table('discovery_offers')->where('tenant_id', $tenant->id)->value('public_payload'));
        $this->getJson($directory)->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson($offers)->assertOk()->assertJsonCount(0, 'data.data');

        // A reviewer holding the pre-renewal revision cannot approve the stale request.
        $review(true, $rejectedRevision, 'Approving the earlier request.')->assertStatus(409);
        $this->getJson($directory)->assertOk()->assertJsonCount(0, 'data.data');

        // An identical renewal while pending stays idempotent.
        $renew();
        $this->assertSame($pendingRevision, (int) $storeRow()->revision);
        $this->assertSame(1, (int) $storeRow()->status);

        // Explicit fresh review with the current revision permits reappearance.
        $review(true, $pendingRevision, 'Fresh verification passed.')->assertOk();
        $tenant->run(fn () => app(DiscoveryServiceInterface::class)->reconcile($tenant->id));
        $this->getJson($offers)->assertOk()->assertJsonCount(1, 'data.data');
        $this->getJson($directory)->assertOk()->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.reference', (string) $pending->id)->assertJsonPath('data.data.0.shop_url', $storeUrl);

        // An identical renewal after approval neither re-opens review nor revokes publication.
        $renew();
        $approved = $storeRow();
        $this->assertSame(2, (int) $approved->status);
        $this->assertSame($pendingRevision + 1, (int) $approved->revision);
        $this->assertNotNull($approved->reviewed_at);
        $this->getJson($directory)->assertOk()->assertJsonCount(1, 'data.data');
    }

    private function fixture(): array
    {
        $tenant = Tenant::factory()->create();
        $variant = $this->createActiveVariant($tenant->id);
        $variant->product->forceFill(['published_at' => now()->subMinute()])->save();
        $inventory = app(InventoryServiceInterface::class);
        $balance = $inventory->getOrCreateBalance($variant->id, $inventory->getDefaultLocation($tenant->id)->id, $tenant->id);
        $balance->update(['on_hand' => 5]);

        return [$tenant, $variant, $balance];
    }

    private function publish(Tenant $tenant, int $productId): void
    {
        $service = app(DiscoveryServiceInterface::class);
        $tenant->run(function () use ($service, $tenant, $productId): void {
            $service->optInStore($tenant->id, ['opted_in' => true, 'storefront_url' => 'https://shop.example.test']);
            $service->optInOffer($tenant->id, $productId, true);
        });
        $this->approve($tenant, $productId);
        $tenant->run(fn () => $service->reconcile($tenant->id));
    }

    private function approve(Tenant $tenant, ?int $productId = null): void
    {
        $admin = Admin::create(['name' => 'Reviewer', 'username' => 'reviewer'.uniqid(), 'email' => uniqid().'@example.test', 'phone' => (string) random_int(10000000, 99999999), 'password' => 'Sup3rSecret!1', 'role_id' => Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL])->id, 'is_active' => 1]);
        $service = app(DiscoveryServiceInterface::class);
        $service->review($tenant->id, null, true, 'Verified the store domain and consent.', $admin->id, (int) DB::table('discovery_stores')->where('tenant_id', $tenant->id)->value('revision'));
        if ($productId !== null) {
            $service->review($tenant->id, $productId, true, 'Approved the selected public offer.', $admin->id, (int) DB::table('discovery_offers')->where('tenant_id', $tenant->id)->where('product_id', $productId)->value('revision'), app(DiscoveryRepository::class)->sourceHash($tenant->id, $productId));
        }
    }

    private function staff(Tenant $tenant): TenantAdmin
    {
        return TenantAdmin::create(['tenant_id' => $tenant->id, 'role_id' => TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL])->id, 'name' => 'Publisher', 'username' => 'publisher'.uniqid(), 'email' => uniqid().'@example.test', 'phone' => (string) random_int(10000000, 99999999), 'password' => 'Sup3rSecret!1', 'is_active' => 1]);
    }
}
