<?php

declare(strict_types=1);

namespace Modules\OrderReturn\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\Tests\Feature\Concerns\BuildsReturnFixtures;
use Modules\Settings\App\Contracts\TenantSettingServiceInterface;
use Tests\TestCase;

/**
 * US1 / REQ-053-001, 009, 010, 011.
 *
 * checkEligibility() never throws — the verdict is the return value — so
 * every assertion here reads a structured result rather than catching.
 */
class ReturnEligibilityTest extends TestCase
{
    use BuildsReturnFixtures;
    use RefreshDatabase;

    private ReturnServiceInterface $returns;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpReturnFixtures();
        $this->returns = app(ReturnServiceInterface::class);
    }

    public function test_delivered_order_inside_the_window_is_eligible(): void
    {
        [$product, $variant] = $this->createProductWithVariant();
        $order = $this->createDeliveredOrder('100.00', deliveredDaysAgo: 1);
        $items = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => 2, 'product_id' => (int) $product->id, 'variant_id' => (int) $variant->id],
        ]);

        $verdict = $this->returns->checkEligibility($order, $this->linePayload($items), $this->tenantId);

        $this->assertTrue($verdict['eligible']);
        $this->assertSame([], $verdict['reasons']);
        $this->assertNotNull($verdict['delivered_at']);
        $this->assertSame(2, $verdict['lines'][0]['returnable_quantity']);
    }

    public function test_undelivered_order_is_rejected_as_not_delivered_not_as_expired(): void
    {
        $order = $this->createUndeliveredOrder();
        $items = $this->createOrderItems($order, [['line_total' => '100.00']]);

        $verdict = $this->returns->checkEligibility($order, $this->linePayload($items), $this->tenantId);

        $this->assertFalse($verdict['eligible']);
        $this->assertContains('order_not_delivered', $verdict['reasons']);
        // The distinction matters: goods still in transit must not be denied
        // on the grounds that a clock they never started has run out.
        $this->assertNotContains('window_expired', $verdict['reasons']);
        $this->assertNull($verdict['delivered_at']);
    }

    public function test_order_delivered_beyond_the_tenant_window_is_expired(): void
    {
        config()->set('orderreturn.return_window_days', 60);
        app(TenantSettingServiceInterface::class)->update($this->tenantId, ['return_window_days' => 7]);

        $order = $this->createDeliveredOrder('100.00', deliveredDaysAgo: 30);
        $items = $this->createOrderItems($order, [['line_total' => '100.00']]);

        $verdict = $this->returns->checkEligibility($order, $this->linePayload($items), $this->tenantId);

        $this->assertFalse($verdict['eligible']);
        $this->assertContains('window_expired', $verdict['reasons']);
        $this->assertSame(7, $verdict['window_days']);
    }

    public function test_unpaid_order_is_rejected(): void
    {
        $order = $this->createDeliveredOrder();
        $order->forceFill(['payment_status' => OrderPaymentStatus::PENDING->value])->saveQuietly();
        $items = $this->createOrderItems($order, [['line_total' => '100.00']]);

        $verdict = $this->returns->checkEligibility($order->fresh(), $this->linePayload($items), $this->tenantId);

        $this->assertFalse($verdict['eligible']);
        $this->assertContains('order_not_paid', $verdict['reasons']);
    }

    public function test_product_flagged_not_returnable_fails_that_line_only(): void
    {
        [$returnable, $variantA] = $this->createProductWithVariant(isReturnable: true);
        [$blocked, $variantB] = $this->createProductWithVariant(isReturnable: false);

        $order = $this->createDeliveredOrder();
        $items = $this->createOrderItems($order, [
            ['line_total' => '50.00', 'product_id' => (int) $returnable->id, 'variant_id' => (int) $variantA->id],
            ['line_total' => '50.00', 'product_id' => (int) $blocked->id, 'variant_id' => (int) $variantB->id],
        ]);

        $verdict = $this->returns->checkEligibility($order, $this->linePayload($items), $this->tenantId);

        $this->assertFalse($verdict['eligible']);
        $this->assertTrue($verdict['lines'][0]['eligible']);
        $this->assertFalse($verdict['lines'][1]['eligible']);
        $this->assertSame('product_not_returnable', $verdict['lines'][1]['reason']);
    }

    public function test_line_from_another_order_is_reported_as_not_in_order(): void
    {
        $order = $this->createDeliveredOrder();
        $this->createOrderItems($order, [['line_total' => '100.00']]);

        $other = $this->createDeliveredOrder();
        $foreign = $this->createOrderItems($other, [['line_total' => '100.00']])[0];

        $verdict = $this->returns->checkEligibility(
            $order,
            [['order_item_id' => (int) $foreign->id, 'quantity' => 1]],
            $this->tenantId,
        );

        $this->assertFalse($verdict['eligible']);
        $this->assertSame('line_not_in_order', $verdict['lines'][0]['reason']);
    }

    /**
     * REQ-053-009: the unit guard. Refund's headroom check only binds once a
     * refund exists, so it cannot stop repeated return requests for the same
     * unit — this guard has to.
     */
    public function test_requesting_more_units_than_purchased_is_rejected(): void
    {
        $order = $this->createDeliveredOrder();
        $item = $this->createOrderItems($order, [['line_total' => '100.00', 'quantity' => 2]])[0];

        $verdict = $this->returns->checkEligibility(
            $order,
            [['order_item_id' => (int) $item->id, 'quantity' => 3]],
            $this->tenantId,
        );

        $this->assertFalse($verdict['eligible']);
        $this->assertSame('quantity_exceeds_available', $verdict['lines'][0]['reason']);
    }

    public function test_units_already_claimed_by_a_live_return_are_not_available_again(): void
    {
        [$product, $variant] = $this->createProductWithVariant();
        $order = $this->createDeliveredOrder();
        $item = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'quantity' => 2, 'product_id' => (int) $product->id, 'variant_id' => (int) $variant->id],
        ])[0];

        $this->returns->create(
            $order,
            [['order_item_id' => (int) $item->id, 'quantity' => 2]],
            (int) $order->user_id,
            $this->tenantId,
        );

        $verdict = $this->returns->checkEligibility(
            $order,
            [['order_item_id' => (int) $item->id, 'quantity' => 1]],
            $this->tenantId,
        );

        $this->assertFalse($verdict['eligible']);
        $this->assertSame(0, $verdict['lines'][0]['returnable_quantity']);
        $this->assertSame('quantity_exceeds_available', $verdict['lines'][0]['reason']);
    }

    public function test_empty_lines_expands_to_the_whole_order(): void
    {
        [$product, $variant] = $this->createProductWithVariant();
        $order = $this->createDeliveredOrder();
        $this->createOrderItems($order, [
            ['line_total' => '50.00', 'product_id' => (int) $product->id, 'variant_id' => (int) $variant->id],
            ['line_total' => '50.00', 'product_id' => (int) $product->id, 'variant_id' => (int) $variant->id],
        ]);

        $verdict = $this->returns->checkEligibility($order, [], $this->tenantId);

        $this->assertCount(2, $verdict['lines']);
        $this->assertTrue($verdict['eligible']);
    }

    public function test_order_from_another_tenant_is_not_eligible(): void
    {
        $order = $this->createDeliveredOrder();
        $this->createOrderItems($order, [['line_total' => '100.00']]);

        $verdict = $this->returns->checkEligibility($order, [], $this->tenantId + 999);

        $this->assertFalse($verdict['eligible']);
        $this->assertContains('order_not_in_tenant', $verdict['reasons']);
    }
}
