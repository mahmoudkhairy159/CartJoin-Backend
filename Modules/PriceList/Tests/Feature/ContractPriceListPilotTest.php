<?php

declare(strict_types=1);

namespace Modules\PriceList\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Cart\App\Contracts\ShippingEstimatorInterface;
use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Commission\App\Contracts\CommissionAvailabilityInterface;
use Modules\Commission\App\Contracts\CommissionClawbackPortInterface;
use Modules\Coupon\App\Models\Coupon;
use Modules\Currency\App\Models\Currency;
use Modules\Inventory\App\Contracts\InventoryServiceInterface;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Product\App\Enums\ProductStatus;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPaymentEvidenceServiceInterface;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\SettlementPaymentEvidenceKind;
use Modules\SettlementPayout\App\Models\Settlement;
use Modules\Tenant\App\Models\Tenant;
use Modules\Tenant\App\Models\TenantSetting;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\User\App\Models\User;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Tests\TestCase;

final class ContractPriceListPilotTest extends TestCase
{
    use RefreshDatabase {
        refreshTestDatabase as private refreshDisposableDatabase;
    }

    protected function refreshTestDatabase()
    {
        if (getenv('PRICE_LIST_PILOT_LOCAL_MYSQL') !== '1') {
            if (! $this->usingInMemoryDatabase()) {
                throw new \RuntimeException('The pilot requires an in-memory database or an explicit local MySQL transaction.');
            }
            $this->refreshDisposableDatabase();

            return;
        }
        $connection = DB::connection();
        if (! app()->environment('testing') || $connection->getDriverName() !== 'mysql'
            || ! in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
            || $connection->getDatabaseName() !== 'cartjoin_db') {
            throw new \RuntimeException('The pilot may only transact against the migrated local cartjoin_db.');
        }

        // Never run migrate:fresh on the developer's schema.
        $this->beginDatabaseTransaction();
    }

    public function test_pilot_company_channel_approval_checkout_settlement_and_partial_refund(): void
    {
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Queue::fake();
        $start = CarbonImmutable::now('UTC')->startOfSecond();
        $this->travelTo($start);
        $tenant = Tenant::factory()->create();
        $tenantId = (int) $tenant->id;
        TenantSetting::query()->updateOrCreate(['tenant_id' => $tenantId], ['payout_hold_days' => 0]);
        $vendor = Vendor::factory()->create();
        $vendorId = (int) $vendor->id;
        $buyer = User::factory()->create(['tenant_id' => $tenantId]);
        $outsider = User::factory()->create(['tenant_id' => $tenantId]);
        $currency = Currency::query()->where('code', 'USD')->first() ?? Currency::factory()->usd()->create(['is_active' => 1]);
        config([
            'tenancy.enabled' => true,
            'tenancy.storefront_channel_hosts' => ['trade-pilot.test' => $tenantId, 'public-pilot.test' => $tenantId],
            'pricelist.contract_tenants' => (string) $tenantId,
            'pricelist.priority_tenants' => (string) $tenantId,
            'cart.default_currency' => 'USD',
            'pricing.tenant_tax_mode' => 'exclusive',
        ]);
        $this->mock(ShippingEstimatorInterface::class)->shouldReceive('estimate')->andReturn([['id' => 1, 'cost' => '0.00']]);
        DB::table('tenant_vendors')->insert([
            'tenant_id' => $tenantId, 'vendor_id' => $vendorId, 'status' => 2, 'commission_percentage' => '10.00',
        ]);
        $perm = TenantRole::create(['tenant_id' => $tenantId, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $staff = TenantAdmin::factory()->forTenant($tenantId)->create(['role_id' => $perm->id]);
        $seller = VendorAdmin::factory()->forVendor($vendorId)->create();
        $product = Product::factory()->create(['tenant_id' => $tenantId, 'vendor_id' => $vendorId,
            'status' => ProductStatus::ACTIVE, 'published_at' => $start->subMinute()]);
        $variant = ProductVariant::factory()->create(['tenant_id' => $tenantId, 'product_id' => $product->id, 'price' => '24.00', 'is_active' => true]);
        $this->stock($tenant, $variant);
        PaymentGateway::factory()->cod()->create(['tenant_id' => $tenantId, 'is_active' => true]);
        Coupon::create(['tenant_id' => $tenantId, 'code' => 'PILOT-FLOOR', 'type' => 'fixed', 'value' => '8.00', 'is_active' => 1, 'is_stackable' => 1]);

        $this->actingAs($staff, 'tenant-api');
        $company = $this->postJson('/api/tenant/v1/pricing-contracts/companies', ['name' => 'Pilot Trade'])->assertOk()->json('data.id');
        $location = $this->postJson('/api/tenant/v1/pricing-contracts/locations', ['company_id' => $company, 'name' => 'East'])->assertOk()->json('data.id');
        $channel = $this->postJson('/api/tenant/v1/pricing-contracts/channels', ['host' => 'trade-pilot.test', 'name' => 'Trade'])->assertOk()->json('data.id');
        $this->postJson('/api/tenant/v1/pricing-contracts/memberships', ['user_id' => $buyer->id, 'location_id' => $location])->assertOk();
        $assignment = ['company_id' => $company, 'location_id' => $location, 'channel_id' => $channel];
        $this->postJson('/api/tenant/v1/pricing-contracts/assortment', ['product_id' => $product->id, ...$assignment])->assertOk();
        $draft = $this->postJson('/api/tenant/v1/price-lists/drafts', [
            'name' => 'Pilot trade terms', 'currency_id' => $currency->id, 'audience_type' => 1, ...$assignment,
        ])->assertCreated()->json('data');
        $path = '/api/tenant/v1/price-lists/'.$draft['price_list_id'];
        $revision = $this->postJson($path.'/draft/items', ['expected_revision' => $draft['revision'], 'items' => [
            ['variant_id' => $variant->id, 'min_quantity' => 1, 'price' => '19.00'],
            ['variant_id' => $variant->id, 'min_quantity' => 2, 'price' => '16.00'],
        ]])->assertOk()->json('data.revision');
        $this->postJson($path.'/draft/publish', ['expected_revision' => $revision])->assertUnprocessable();
        $agreement = $this->postJson($path.'/vendor-agreements', [
            'expected_revision' => $revision, 'variant_id' => $variant->id, 'unit_floor' => '14.00',
            'allow_stacking' => true, 'funding_owner' => 2, 'tenant_funding_per_unit' => '2.00',
        ])->assertCreated()->json('data.id');
        $this->actingAs($seller, 'vendor-api')
            ->postJson('/api/vendor/v1/price-list-agreements/'.$agreement.'/approve', [], ['X-Tenant-ID' => (string) $tenantId])
            ->assertOk()->assertJsonPath('data.state', 2);
        $this->actingAs($staff, 'tenant-api')->postJson($path.'/draft/publish', ['expected_revision' => $revision])->assertOk();
        $this->postJson($path.'/preview', ['customer_id' => $buyer->id, 'variant_id' => $variant->id,
            'currency_id' => $currency->id, 'channel_id' => $channel, 'quantity' => 2])
            ->assertOk()->assertJsonPath('data.preview_unit_amount', '16.00')->assertJsonPath('data.buyer_location_id', $location);

        $trade = 'http://trade-pilot.test/api/user/v1';
        $public = 'http://public-pilot.test/api/user/v1';
        $quote = "/products/{$variant->id}/price-quote?mode=display&quantity=2";
        $productPath = '/storefront/products/'.$product->slug;
        $this->actingAs($outsider, 'user-api')->getJson($trade.$quote)->assertNotFound();
        $this->getJson($trade.$productPath)->assertNotFound();
        $this->actingAs($buyer, 'user-api')->getJson($public.$quote)->assertNotFound();
        $this->getJson($public.$productPath)->assertNotFound();
        $this->getJson($trade.$productPath)->assertOk();
        $this->getJson($trade.$quote)->assertOk()->assertJsonPath('data.payable_unit_amount', '16.00');
        $this->postJson($trade.'/cart/items', ['variant_id' => $variant->id, 'quantity' => 2])->assertSuccessful();
        $this->postJson($trade.'/cart/coupon', ['code' => 'PILOT-FLOOR'])->assertOk();
        $this->getJson($trade.'/cart')->assertOk()->assertJsonPath('data.grand_total', '28.00');
        $checkout = ['shipping_method_id' => 1, 'payment_method' => 'cod', 'shipping_address' => [
            'first_name' => 'Pilot', 'last_name' => 'Buyer', 'phone' => '+201001234567', 'address_line_1' => '1 Test Street',
            'city' => 'Cairo', 'country' => 'EG', 'postal_code' => '12345',
        ]];
        $offer = $this->postJson($trade.'/cart/shipping-estimate', ['address' => ['country' => 'EG', 'region' => 'Cairo']])->assertOk()->json('data.0.quote');
        $basket = ['purchase_cycle' => $offer['purchase_cycle'], 'basket_version' => $offer['basket_version']];
        $session = $this->postJson($trade.'/checkout/start', $basket, ['Idempotency-Key' => (string) Str::uuid()])->assertOk()->json('data.checkout_id');
        $checkout += $basket + ['checkout_id' => $session, 'quote_revision' => $offer['revision'], 'tender_revision' => $offer['tender_revision'],
            'wallet_hold_public_id' => null, 'quoted_external_payment_due' => $offer['external_payment_due']];
        $this->postJson($public.'/checkout', $checkout, ['Idempotency-Key' => (string) Str::uuid()])->assertUnprocessable();
        $this->postJson($trade.'/checkout', $checkout, ['Idempotency-Key' => (string) Str::uuid()])->assertCreated();
        $order = Order::query()->where('tenant_id', $tenantId)->sole();
        $line = $order->items()->sole();
        self::assertSame('28.00', $order->grand_total);
        self::assertSame('4.00', $line->tenant_price_list_funding);
        self::assertSame((int) $agreement, $line->price_list_snapshot['vendor_agreement']['proposal_id']);
        self::assertSame('4.00', $line->tenant_coupon_funding);

        $this->actingAs($staff, 'tenant-api');
        $payment = Payment::query()->where('tenant_id', $tenantId)->where('invoice_id', $order->invoice_id)->sole();
        $this->travelTo($start->addMinute());
        $this->postJson('/api/tenant/v1/payments/'.$payment->id.'/approve')->assertOk();
        self::assertSame(PaymentStatus::PAID, $payment->fresh()->status);
        self::assertNotNull($order->fresh()->settlement_completed_at);

        $reviewer = TenantAdmin::factory()->forTenant($tenantId)->create(['role_id' => $perm->id]);
        $evidence = app(SettlementPaymentEvidenceServiceInterface::class);
        $cashCollection = $evidence->submit($tenantId, (int) $staff->id, [
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'kind' => SettlementPaymentEvidenceKind::MARKETPLACE_COD->value,
            'amount' => (string) $payment->amount,
            'reference' => 'pilot:marketplace-cash-collection',
            'evidence_sha256' => hash('sha256', 'pilot cash collection'),
            'effective_at' => now()->toIso8601String(),
        ]);
        $evidence->review($tenantId, (int) $reviewer->id, $cashCollection->id, true, 'Verified cash collected by the marketplace.');
        $this->travelTo($start->addMinutes(2));
        $commission = app(CreateOrderItemCommissionAction::class)->execute($line);
        self::assertSame('36.00', $commission->commission_base_amount);
        self::assertSame('3.60', $commission->commission_amount);
        self::assertSame(1, app(CommissionAvailabilityInterface::class)->refreshOrder($tenantId, (int) $order->id));

        $this->travelTo($start->addMinutes(3));
        $sale = $this->statement($tenantId, $vendorId, (int) $currency->id, $start, $start->addMinutes(3));
        self::assertSame('32.40', $sale->net_amount);
        self::assertSame('4.00', $sale->lines()->where('source_type', 'price_list_funding')->sole()->amount);
        self::assertSame('28.00', $sale->lines()->where('source_type', 'sale')->sole()->amount);

        $this->travelTo($start->addMinutes(4));
        $refundId = $this->postJson('/api/tenant/v1/orders/'.$order->id.'/refunds', [
            'lines' => [['order_item_id' => $line->id, 'quantity' => 1]], 'amount' => '14.00', 'method' => 'gateway',
            'idempotency_key' => 'price-list-pilot-refund',
        ])->assertCreated()->json('data.0.id');
        $this->actingAs($reviewer, 'tenant-api');
        $this->postJson('/api/tenant/v1/refunds/'.$refundId.'/settle', [
            'settlement_reference' => 'price-list-pilot-refund',
        ])->assertOk();
        $refund = Refund::query()->where('tenant_id', $tenantId)->findOrFail($refundId);
        self::assertSame(RefundStatus::SUCCEEDED, $refund->status);
        self::assertSame('14.00', $refund->amount);
        app(CommissionClawbackPortInterface::class)->handle($refund);

        $this->travelTo($start->addMinutes(5));
        $reversal = $this->statement($tenantId, $vendorId, (int) $currency->id, $start->addMinutes(3), $start->addMinutes(5));
        self::assertSame('-16.20', $reversal->net_amount);
        self::assertSame('-2.00', $reversal->lines()->where('source_type', 'price_list_funding_reversal')->sole()->amount);
        self::assertSame('1.80', $reversal->lines()->where('source_type', 'commission_reversal')->sole()->amount);
    }

    private function statement(int $tenantId, int $vendorId, int $currencyId, CarbonImmutable $from, CarbonImmutable $through): Settlement
    {
        $result = app(SettlementGenerationServiceInterface::class)->generate(new SettlementGenerationData(
            $tenantId, $vendorId, $currencyId, new SettlementPeriod($from->toIso8601String(), $through->toIso8601String(), 'UTC'),
        ));
        self::assertSame('created', $result->outcome);

        return $result->settlement;
    }

    private function stock(Tenant $tenant, ProductVariant $variant): void
    {
        $tenant->run(function () use ($tenant, $variant): void {
            $location = app(InventoryServiceInterface::class)->getDefaultLocation((int) $tenant->id);
            InventoryBalance::create(['tenant_id' => $tenant->id, 'location_id' => $location->id, 'variant_id' => $variant->id,
                'on_hand' => 10, 'reserved' => 0]);
        });
    }
}
