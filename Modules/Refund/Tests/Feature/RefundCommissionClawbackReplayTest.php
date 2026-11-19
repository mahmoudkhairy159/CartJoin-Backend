<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Commission\App\Actions\CreateOrderItemCommissionAction;
use Modules\Commission\App\Contracts\CommissionClawbackPortInterface;
use Modules\Commission\App\Models\CommissionAdjustment;
use Modules\Commission\App\Ports\RefundClawbackHandler;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Product\App\Models\Product;
use Modules\Refund\App\Contracts\RefundCommissionClawbackReplayInterface;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundItem;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Models\Vendor;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class RefundCommissionClawbackReplayTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    private Vendor $vendor;

    private Order $order;

    private OrderItem $item;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tenant = Tenant::factory()->create();
        $this->vendor = Vendor::factory()->create();
        app(TenantContextInterface::class)->initialize($this->tenant, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK);
        DB::table('tenant_vendors')->insert(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id,
            'status' => 2, 'commission_percentage' => '10.00', 'created_at' => now(), 'updated_at' => now()]);
        [$this->order, $this->item] = $this->original();
    }

    protected function tearDown(): void
    {
        app(TenantContextInterface::class)->end();
        parent::tearDown();
    }

    private function original(): array
    {
        $product = Product::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id]);
        $order = Order::factory()->create(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id, 'currency_id' => 1, 'grand_total' => '100.00']);
        $item = OrderItem::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $order->id,
            'vendor_id' => $this->vendor->id, 'product_id' => $product->id, 'line_total' => '100.00', 'tax_amount' => '0.00', 'quantity' => 1]);
        app(CreateOrderItemCommissionAction::class)->execute($item);

        return [$order, $item];
    }

    private function refund(int $status = 3, ?OrderItem $item = null, array $overrides = []): Refund
    {
        $refund = Refund::factory()->create(['tenant_id' => $this->tenant->id, 'order_id' => $this->order->id,
            'currency_id' => 1, 'status' => $status, 'amount' => '50.00', 'settled_at' => $status === 3 ? now() : null, ...$overrides]);
        RefundItem::factory()->create(['refund_id' => $refund->id, 'order_item_id' => ($item ?? $this->item)->id,
            'quantity' => 1, 'amount' => '50.00', 'tax_amount' => '0.00']);

        return $refund;
    }

    public function test_actual_clawback_is_idempotent_and_preserves_constrained_original_items(): void
    {
        [$otherOrder, $otherItem] = $this->original();
        $refund = $this->refund();
        RefundItem::factory()->create(['refund_id' => $refund->id, 'order_item_id' => $otherItem->id,
            'quantity' => 1, 'amount' => '50.00', 'tax_amount' => '0.00']);
        $this->refund(4);
        $this->refund(3, $otherItem); // selected foreign-to-refund-order item
        $this->refund(3, overrides: ['currency_id' => 2]);
        $otherTenant = Tenant::factory()->create();
        $this->refund(3, overrides: ['tenant_id' => $otherTenant->id]);
        $service = app(RefundCommissionClawbackReplayInterface::class);
        $service->replayForOrderItems((int) $this->tenant->id, [(int) $this->item->id, (int) $otherItem->id]);
        $service->replayForOrderItems((int) $this->tenant->id, [(int) $this->item->id]);
        self::assertSame(1, CommissionAdjustment::query()->count());
        $adjustment = CommissionAdjustment::query()->firstOrFail();
        self::assertSame($refund->id, $adjustment->refund_id);
        self::assertSame($this->item->id, $adjustment->order_item_id);
        self::assertSame('-5.00', $adjustment->amount);
        self::assertSame(3, $refund->fresh()->status->value);
        self::assertSame('50.00', $refund->fresh()->amount);
    }

    public function test_refund_id_pages_do_not_truncate_a_lifetime_after_two_hundred_refunds(): void
    {
        for ($i = 0; $i < 205; $i++) {
            $this->refund();
        }
        $this->refund(4);
        $this->mock(CommissionClawbackPortInterface::class)->shouldReceive('handle')->times(205)
            ->withArgs(fn (Refund $refund): bool => $refund->status->value === 3 && $refund->items->count() === 1);
        app(RefundCommissionClawbackReplayInterface::class)->replayForOrderItems((int) $this->tenant->id, [(int) $this->item->id]);
        self::assertSame(206, Refund::query()->count());
    }

    public function test_actual_clawback_failure_rolls_back_replay_and_propagates_for_retry(): void
    {
        $refund = $this->refund();
        $actual = app(RefundClawbackHandler::class);
        $this->app->instance(CommissionClawbackPortInterface::class, new class($actual) implements CommissionClawbackPortInterface
        {
            public function __construct(private RefundClawbackHandler $actual) {}

            public function handle(Refund $refund): void
            {
                $this->actual->handle($refund);
                throw new \RuntimeException('Controlled retryable clawback failure');
            }
        });
        try {
            app(RefundCommissionClawbackReplayInterface::class)->replayForOrderItems((int) $this->tenant->id, [(int) $this->item->id]);
            self::fail('Clawback failure must propagate.');
        } catch (\RuntimeException $error) {
            self::assertSame('Controlled retryable clawback failure', $error->getMessage());
        }
        self::assertSame(0, CommissionAdjustment::query()->count());
        self::assertSame(3, $refund->fresh()->status->value);
    }

    public function test_scope_and_bounded_positive_original_ids_are_validated_before_any_clawback(): void
    {
        $this->mock(CommissionClawbackPortInterface::class)->shouldNotReceive('handle');
        $service = app(RefundCommissionClawbackReplayInterface::class);
        foreach ([[0], ['1'], range(1, 201)] as $invalid) {
            try {
                $service->replayForOrderItems((int) $this->tenant->id, $invalid);
                self::fail('Invalid original item IDs must be rejected.');
            } catch (HttpException $error) {
                self::assertSame(422, $error->getStatusCode());
            }
        }
        $service->replayForOrderItems((int) $this->tenant->id, []);
        $other = Tenant::factory()->create();
        try {
            $service->replayForOrderItems((int) $other->id, [(int) $this->item->id]);
            self::fail('Wrong resolved tenant must be hidden.');
        } catch (HttpException $error) {
            self::assertSame(404, $error->getStatusCode());
        }
    }
}
