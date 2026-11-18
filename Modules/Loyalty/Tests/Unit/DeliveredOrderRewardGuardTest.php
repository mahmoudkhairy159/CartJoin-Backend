<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Unit;

use Modules\Loyalty\App\Contracts\OrderRewardReconciliationInterface;
use Modules\Loyalty\App\Listeners\ApplyRefundLoyaltyCompensation;
use Modules\Loyalty\App\Listeners\AwardDeliveredOrderLoyalty;
use Modules\Loyalty\App\Listeners\ReconcilePaidOrderRewards;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Models\Payment;
use Modules\Refund\App\Events\RefundSucceeded;
use Modules\Refund\App\Models\Refund;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class DeliveredOrderRewardGuardTest extends TestCase
{
    public static function deliverySignals(): array
    {
        return [[false], [true]];
    }

    #[DataProvider('deliverySignals')]
    public function test_delivery_retains_the_original_test_signal_for_fresh_fact_reconciliation(bool $test): void
    {
        $rewards = \Mockery::mock(OrderRewardReconciliationInterface::class);
        $rewards->shouldReceive('request')->once()->with(4, 7, $test);
        $order = (new Order)->forceFill(['id' => 7, 'tenant_id' => 4]);
        (new AwardDeliveredOrderLoyalty($rewards))->handle(new OrderDelivered($order, $test));
        self::assertSame(7, $order->id);
    }

    public function test_old_queued_delivery_without_new_metadata_requests_reconciliation(): void
    {
        $rewards = \Mockery::mock(OrderRewardReconciliationInterface::class);
        $rewards->shouldReceive('request')->once()->with(4, 7, false);
        $reflection = new \ReflectionClass(OrderDelivered::class);
        $event = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('order')->setValue($event, (new Order)->forceFill(['id' => 7, 'tenant_id' => 4]));
        (new AwardDeliveredOrderLoyalty($rewards))->handle($event);
        self::assertFalse(isset($event->isTest));
    }

    #[DataProvider('deliverySignals')]
    public function test_collection_requests_reconciliation_without_faking_another_delivery(bool $test): void
    {
        $rewards = \Mockery::mock(OrderRewardReconciliationInterface::class);
        $rewards->shouldReceive('request')->once()->with(4, 7, $test);
        $payment = (new Payment)->forceFill(['order_id' => 7, 'tenant_id' => 4, 'metadata' => ['is_test' => $test]]);
        (new ReconcilePaidOrderRewards($rewards))->handle(new PaymentSucceeded($payment));
        self::assertSame(7, $payment->order_id);
    }

    public function test_refund_requests_the_same_purchase_work_instead_of_a_stale_refund_snapshot(): void
    {
        $rewards = \Mockery::mock(OrderRewardReconciliationInterface::class);
        $rewards->shouldReceive('request')->once()->with(4, 7);
        $refund = (new Refund)->forceFill(['order_id' => 7, 'tenant_id' => 4]);
        (new ApplyRefundLoyaltyCompensation($rewards))->handle(new RefundSucceeded($refund));
        self::assertSame(7, $refund->order_id);
    }
}
