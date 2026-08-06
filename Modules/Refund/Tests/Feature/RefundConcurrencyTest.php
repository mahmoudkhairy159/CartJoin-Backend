<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Refund\App\Contracts\RefundServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Exceptions\RefundAmountExceededException;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use Tests\TestCase;

class RefundConcurrencyTest extends TestCase
{
    use BuildsRefundFixtures;
    use RefreshDatabase;

    private RefundServiceInterface $refunds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRefundFixtures();
        $this->refunds = app(RefundServiceInterface::class);
    }

    public function test_over_refund_is_rejected(): void
    {
        $order = $this->createOrder('25.00');
        $items = $this->createOrderItems($order, [['line_total' => '25.00']]);
        $this->createPaidPayment($order, '25.00');
        $actor = $this->makeTenantAdmin();

        $this->expectException(RefundAmountExceededException::class);
        $this->refunds->initiate($order, $this->linePayload($items), '30.00', $actor);
    }

    public function test_two_sequential_refunds_never_exceed_captured_amount(): void
    {
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [['line_total' => '100.00']]);
        $this->createPaidPayment($order, '100.00');
        $actor = $this->makeTenantAdmin();

        $first = $this->refunds->initiate($order, $this->linePayload($items), '70.00', $actor);
        $this->assertCount(1, $first);

        try {
            $this->refunds->initiate($order->fresh(), $this->linePayload($items), '40.00', $actor);
            $this->fail('Expected RefundAmountExceededException');
        } catch (RefundAmountExceededException) {
            // expected — headroom reserved by first in-flight/succeeded legs
        }

        $reserved = Refund::where('order_id', $order->id)
            ->whereIn('status', RefundStatus::headroomReservingValues())
            ->get()
            ->reduce(fn (string $carry, Refund $r): string => bcadd($carry, (string) $r->amount, 2), '0.00');

        $this->assertTrue(bccomp($reserved, '100.00', 2) <= 0);
    }
}
