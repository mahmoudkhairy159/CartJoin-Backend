<?php

declare(strict_types=1);

namespace Modules\Commission\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Commission\App\Contracts\CommissionServiceInterface;
use Modules\Commission\App\Events\OrderItemCommissionCreated;
use Modules\Commission\App\Exceptions\CommissionConfigurationException;
use Modules\Commission\App\Listeners\OnOrderConfirmedListener;
use Modules\Commission\App\Models\CommissionRule;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Currency\App\Models\Currency;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Events\OrderConfirmed;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * Backs spec US4 — capture lifecycle: idempotency, snapshot immutability,
 * cross-tenant rejection, rollback safety.
 */
class CommissionCaptureTest extends TestCase
{
    use RefreshDatabase;

    private CreateOrderItemCommissionAction $action;

    private Tenant $tenant;

    private Vendor $vendor;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create();
        $this->currency = Currency::factory()->create();

        \DB::table('tenant_vendors')->insert([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => 2,
            'commission_percentage' => '10.00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->action = $this->app->make(CreateOrderItemCommissionAction::class);
    }

    private function makePaidOrderWithItem(string $lineTotal = '100.00', string $taxAmount = '0.00', int $quantity = 1): array
    {
        $productId = $this->createProductRow();
        $order = Order::factory()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => null,
            'currency_id' => $this->currency->id,
            'grand_total' => $lineTotal,
        ]);
        $item = OrderItem::factory()->create([
            'order_id' => $order->id,
            'tenant_id' => $this->tenant->id,
            'product_id' => $productId,
            'line_total' => $lineTotal,
            'tax_amount' => $taxAmount,
            'quantity' => $quantity,
        ]);

        return [$order, $item];
    }

    /**
     * Insert a product row directly to bypass the Product module's
     * translatable booting (which has an unrelated migration column issue
     * in the test env). Commission only needs products.vendor_id.
     */
    private function createProductRow(): int
    {
        return \DB::table('products')->insertGetId([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'type' => 1,
            'status' => 1,
            'sku' => 'SKU-'.uniqid(),
            'slug' => 'p-'.uniqid(),
            'is_featured' => 0,
            'sort_order' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_capture_creates_one_commission_per_vendor_owned_item(): void
    {
        [$order, $item] = $this->makePaidOrderWithItem('100.00', '0.00', 1);

        $commission = $this->action->execute($item);

        $this->assertNotNull($commission);
        $this->assertSame('10.00', (string) $commission->commission_amount); // 10% of 100
        $this->assertSame('100.00', (string) $commission->gross_amount);
        $this->assertSame('100.00', (string) $commission->commission_base_amount);
        $this->assertDatabaseCount('order_item_commissions', 1);
    }

    public function test_capture_rejected_by_a_saving_listener_aborts_posting(): void
    {
        [, $item] = $this->makePaidOrderWithItem();
        OrderItemCommission::saving(static fn (): bool => false);

        try {
            $this->action->execute($item);
            self::fail('A rejected fee cannot complete capture.');
        } catch (\RuntimeException $exception) {
            self::assertSame('Commission capture persistence was cancelled.', $exception->getMessage());
        }

        $this->assertDatabaseCount('order_item_commissions', 0);
    }

    public function test_replayed_event_is_idempotent(): void
    {
        [$order, $item] = $this->makePaidOrderWithItem();

        $first = $this->action->execute($item);
        $second = $this->action->execute($item);

        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseCount('order_item_commissions', 1);
    }

    public function test_capture_validates_order_ids_and_rejects_a_foreign_order_despite_a_body_override(): void
    {
        [$order] = $this->makePaidOrderWithItem();
        $other = Tenant::factory()->create();
        $role = TenantRole::create(['tenant_id' => $other->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $other->id, 'role_id' => $role->id]);
        $url = '/api/tenant/v1/commissions/capture';

        $this->postJson($url)->assertUnauthorized();
        $this->actingAs($actor, 'tenant-api')->postJson($url, ['order_id' => 0])
            ->assertUnprocessable()->assertJsonValidationErrors('order_id');
        $this->postJson($url, ['order_id' => $order->id, 'tenant_id' => $this->tenant->id])->assertNotFound();
        $this->assertDatabaseCount('order_item_commissions', 0);
    }

    public function test_order_item_capture_rejects_a_foreign_store_and_replays_the_owned_item_once(): void
    {
        [$order, $item] = $this->makePaidOrderWithItem();
        $order->update(['status' => OrderStatus::CONFIRMED]);
        $service = app(CommissionServiceInterface::class);
        $context = app(TenantContextInterface::class);
        $context->run(Tenant::factory()->create(), Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($service, $item): void {
            self::assertNull($service->captureForOrderItem($item->id));
        });
        $this->assertDatabaseCount('order_item_commissions', 0);
        $context->run($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($service, $item): void {
            $captured = $service->captureForOrderItem($item->id);
            self::assertNotNull($captured);
            self::assertSame('10.00', $captured->commission_amount);
            self::assertTrue($captured->is($service->captureForOrderItem($item->id)));
        });
        $this->assertDatabaseCount('order_item_commissions', 1);
    }

    public function test_manual_capture_rejects_a_pending_order(): void
    {
        [$order] = $this->makePaidOrderWithItem();

        $this->expectException(CommissionConfigurationException::class);
        try {
            app(CommissionServiceInterface::class)->captureForOrder($order->id);
        } finally {
            $this->assertDatabaseCount('order_item_commissions', 0);
        }
    }

    public function test_confirmation_records_pending_fee_and_category_before_commit(): void
    {
        [$order, $item] = $this->makePaidOrderWithItem();
        $this->attachCategory((int) $item->product_id, categoryId: 111, isPrimary: true);

        DB::transaction(function () use ($order, $item): void {
            $order->update(['status' => OrderStatus::CONFIRMED]);
            app(OnOrderConfirmedListener::class)->handle(new OrderConfirmed($order));

            $commission = OrderItemCommission::where('tenant_id', $order->tenant_id)->where('order_item_id', $item->id)->firstOrFail();
            $this->assertSame('10.00', $commission->commission_amount);
            $this->assertSame(111, $commission->base_components['category_id']);
            $this->assertNull($commission->available_at);
        });
    }

    public function test_capture_retry_preserves_category_after_an_ambiguous_rate_is_fixed(): void
    {
        [$order, $item] = $this->makePaidOrderWithItem();
        $order->update(['status' => OrderStatus::CONFIRMED]);
        $this->attachCategory((int) $item->product_id, categoryId: 111, isPrimary: true);
        $rule = ['tenant_id' => $order->tenant_id, 'category_id' => 111, 'type' => 'percentage', 'value' => '25.00', 'priority' => 100, 'status' => 'active'];
        CommissionRule::create($rule);
        $conflict = CommissionRule::create($rule);

        app(OnOrderConfirmedListener::class)->handle(new OrderConfirmed($order));
        $this->assertDatabaseHas('commission_capture_failures', ['order_item_id' => $item->id, 'category_id' => 111]);
        $this->assertDatabaseCount('order_item_commissions', 0);

        $conflict->update(['status' => 'inactive']);
        DB::table('product_category')->where('product_id', $item->product_id)->update(['is_primary' => 0]);
        $this->attachCategory((int) $item->product_id, categoryId: 222, isPrimary: true);

        $recovered = $this->action->execute($item->fresh());

        $this->assertSame('25.00', $recovered->commission_amount);
        $this->assertSame(111, $recovered->base_components['category_id']);
        $this->assertDatabaseMissing('commission_capture_failures', ['order_item_id' => $item->id]);
    }

    public function test_snapshot_remains_unchanged_after_rule_update(): void
    {
        // Capture with the 10% contract.
        [$order, $item] = $this->makePaidOrderWithItem('100.00');
        $commission = $this->action->execute($item);
        $originalAmount = $commission->commission_amount;
        $originalSource = $commission->resolution_source;

        // Now add a 25% rule at higher priority.
        CommissionRule::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'product_id' => null,
            'category_id' => null,
            'type' => 'percentage',
            'value' => '25.00',
            'priority' => 100,
            'status' => 'active',
        ]);

        // Re-capture — must return the existing snapshot, unchanged.
        $replay = $this->action->execute($item);

        $this->assertSame((string) $originalAmount, (string) $replay->commission_amount);
        $this->assertSame($originalSource, $replay->resolution_source);
    }

    public function test_delayed_capture_and_retry_keep_the_confirmed_currency_terms(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-10T12:00:00Z'));
        [$order, $item] = $this->makePaidOrderWithItem('100.00');
        $order->update(['status' => OrderStatus::CONFIRMED]);
        DB::table('order_status_history')->insert([
            'tenant_id' => $this->tenant->id,
            'order_id' => $order->id,
            'from_status' => OrderStatus::PENDING->value,
            'to_status' => OrderStatus::CONFIRMED->value,
            'created_at' => '2026-12-02 10:00:00',
        ]);
        $rule = CommissionRule::create([
            'tenant_id' => $this->tenant->id, 'currency_id' => $this->currency->id, 'type' => 'percentage',
            'value' => '5.00', 'fixed_amount' => '2.00', 'minimum_amount' => '8.00',
            'priority' => 80, 'status' => 'active',
            'effective_from' => '2026-12-01 00:00:00', 'effective_until' => '2026-12-05 00:00:00',
        ]);
        CommissionRule::create([
            'tenant_id' => $this->tenant->id, 'currency_id' => $this->currency->id, 'type' => 'fixed', 'value' => '20.00',
            'priority' => 80, 'status' => 'active', 'effective_from' => '2026-12-05 00:00:00',
        ]);

        config()->set('commission.rounding.scale', 3);
        $this->assertNull($this->action->execute($item));
        $receipt = DB::table('commission_capture_failures')->where('order_item_id', $item->id)->value('resolved_rate');
        $this->assertSame('2.00', json_decode($receipt, true, 512, JSON_THROW_ON_ERROR)['fixed_amount']);

        // A retry must use the original resolved terms, even if the underlying row has since changed.
        DB::table('commission_rules')->where('id', $rule->id)->update(['fixed_amount' => '30.00']);
        config()->set('commission.rounding.scale', 2);
        $confirmed = $this->action->execute($item->fresh());
        $this->assertSame('8.00', $confirmed?->commission_amount);
        $this->assertSame($rule->id, $confirmed->commission_rule_id);
        $this->assertSame([
            'type' => 'percentage', 'value' => '5.00', 'currency_id' => $this->currency->id,
            'fixed_amount' => '2.00', 'minimum_amount' => '8.00',
            'effective_from' => '2026-12-01T00:00:00+00:00',
            'effective_until' => '2026-12-05T00:00:00+00:00',
            'as_of' => '2026-12-02T10:00:00+00:00',
        ], $confirmed->rateSnapshot());
        $this->assertDatabaseMissing('commission_capture_failures', ['order_item_id' => $item->id]);
        $this->assertSame($confirmed->id, $this->action->execute($item->fresh())?->id);
    }

    public function test_preview_applies_currency_terms_at_the_requested_instant(): void
    {
        $role = TenantRole::create(['tenant_id' => $this->tenant->id, 'permission_type' => 1]);
        $actor = TenantAdmin::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]);
        $rule = CommissionRule::create([
            'tenant_id' => $this->tenant->id, 'currency_id' => $this->currency->id, 'type' => 'percentage',
            'value' => '5.00', 'fixed_amount' => '2.00', 'minimum_amount' => '8.00',
            'priority' => 80, 'status' => 'active',
            'effective_from' => '2026-12-01 00:00:00', 'effective_until' => '2026-12-05 00:00:00',
        ]);
        $url = '/api/tenant/v1/commissions/preview';
        $query = ['vendor_id' => $this->vendor->id, 'currency_id' => $this->currency->id, 'amount' => '100.00', 'quantity' => 2];

        $this->getJson($url.'?'.http_build_query($query))->assertUnauthorized();
        $this->actingAs($actor, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->getJson($url.'?'.http_build_query($query + ['as_of' => '2026-12-01T02:00:00+02:00']))
            ->assertOk()
            ->assertJsonPath('data.resolution.rule_id', $rule->id)
            ->assertJsonPath('data.resolution.as_of', '2026-12-01T00:00:00+00:00')
            ->assertJsonPath('data.resolution.currency_id', $this->currency->id)
            ->assertJsonPath('data.resolution.fixed_amount', '2.00')
            ->assertJsonPath('data.resolution.minimum_amount', '8.00')
            ->assertJsonPath('data.commission.amount', '8.00')
            ->assertJsonPath('data.non_binding', true);
        $this->getJson($url.'?'.http_build_query($query + ['as_of' => '2026-12-05T00:00:00Z']))
            ->assertOk()
            ->assertJsonPath('data.resolution.rule_id', null)
            ->assertJsonPath('data.commission.amount', '10.00');
        $this->getJson($url.'?'.http_build_query($query + ['as_of' => '2026-12-01T02:00:00']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('as_of');
    }

    public function test_item_with_deleted_product_is_skipped(): void
    {
        [$order, $item] = $this->makePaidOrderWithItem();
        // Detach the product so no vendor can be derived.
        $item->update(['product_id' => 999999]);

        $commission = $this->action->execute($item);

        $this->assertNull($commission);
        $this->assertDatabaseCount('order_item_commissions', 0);
    }

    public function test_cross_tenant_order_item_is_rejected(): void
    {
        [$order, $item] = $this->makePaidOrderWithItem();

        // Make the order's tenant disagree with the item's tenant.
        // `Order` uses ImmutableTenantAssignment, so `$order->update()` would
        // throw before the action ever runs — the guard under test here is the
        // action's own consistency check against a row that is *already*
        // inconsistent, so seed that state through the query builder and
        // bypass the model events deliberately.
        $foreignTenant = Tenant::factory()->create();
        DB::table('orders')->where('id', $order->id)->update(['tenant_id' => $foreignTenant->id]);
        $item->refresh();

        $commission = $this->action->execute($item);

        $this->assertNull($commission);
        $this->assertDatabaseCount('order_item_commissions', 0);
    }

    public function test_event_dispatched_after_capture(): void
    {
        Event::fake([OrderItemCommissionCreated::class]);

        [$order, $item] = $this->makePaidOrderWithItem();

        $this->action->execute($item);

        Event::assertDispatched(OrderItemCommissionCreated::class, function (OrderItemCommissionCreated $e) use ($item): bool {
            return $e->orderItemId === $item->id;
        });
    }

    /**
     * Regression: the action used to read `$product->category_id`, a column
     * that does not exist. The null-coalesce hid the mistake, so the resolver
     * was always handed a null category and a category-scoped rule could
     * never match — every such line silently fell through to the vendor rate.
     */
    public function test_category_scoped_rule_matches_via_the_product_category_pivot(): void
    {
        [$order, $item] = $this->makePaidOrderWithItem('100.00', '0.00', 1);

        $this->attachCategory((int) $item->product_id, categoryId: 4242, isPrimary: true);

        CommissionRule::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => null,
            'product_id' => null,
            'category_id' => 4242,
            'type' => 'percentage',
            'value' => '25.00',
            'priority' => 100,
            'status' => 'active',
        ]);

        $commission = $this->action->execute($item);

        $this->assertNotNull($commission);
        // 25% of 100 — the category rule, not the 10% vendor agreement.
        $this->assertSame('25.00', (string) $commission->commission_amount);
        $this->assertSame('category_rule', $commission->resolution_source);
    }

    /**
     * A product may sit in several categories but the resolver takes exactly
     * one, so the pivot's `is_primary` flag decides — not the lowest id,
     * which is only the fallback for rows imported without the flag.
     */
    public function test_primary_category_wins_over_a_lower_numbered_sibling(): void
    {
        [$order, $item] = $this->makePaidOrderWithItem('100.00', '0.00', 1);

        // Lower id, but NOT primary — must lose.
        $this->attachCategory((int) $item->product_id, categoryId: 111, isPrimary: false);
        $this->attachCategory((int) $item->product_id, categoryId: 777, isPrimary: true);

        CommissionRule::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => null,
            'product_id' => null,
            'category_id' => 777,
            'type' => 'percentage',
            'value' => '25.00',
            'priority' => 100,
            'status' => 'active',
        ]);

        $commission = $this->action->execute($item);

        $this->assertNotNull($commission);
        $this->assertSame('25.00', (string) $commission->commission_amount);
        $this->assertSame('category_rule', $commission->resolution_source);
    }

    /**
     * `product_category.category_id` carries no FK, so the pivot row alone is
     * enough to exercise resolution without booting the Category module.
     */
    private function attachCategory(int $productId, int $categoryId, bool $isPrimary): void
    {
        \DB::table('product_category')->insert([
            'product_id' => $productId,
            'category_id' => $categoryId,
            'is_primary' => $isPrimary ? 1 : 0,
        ]);
    }
}
