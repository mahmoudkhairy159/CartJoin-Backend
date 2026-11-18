<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Unit;

use Illuminate\Database\Eloquent\Collection;
use Modules\Loyalty\App\Contracts\LoyaltyAllocationInterface;
use Modules\Loyalty\App\Contracts\LoyaltyEarningInterface;
use Modules\Loyalty\App\DTOs\AwardResult;
use Modules\Loyalty\App\Listeners\AwardDeliveredOrderLoyalty;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Events\OrderDelivered;
use Modules\Order\App\Models\Order;
use Modules\Order\App\Models\OrderItem;
use Modules\Product\App\Models\Product;
use Modules\User\App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

final class DeliveredOrderRewardGuardTest extends TestCase
{
    #[DataProvider('unpaidStatuses')]
    public function test_delivery_is_not_evidence_of_payment(PaymentStatus $status): void
    {
        $earning = \Mockery::mock(LoyaltyEarningInterface::class);
        $allocations = \Mockery::mock(LoyaltyAllocationInterface::class);
        $earning->shouldNotReceive('awardDeliveredItems');
        $allocations->shouldNotReceive('forOrder');
        $order = new Order(['payment_status' => $status]);
        (new AwardDeliveredOrderLoyalty($earning, $allocations))->handle(new OrderDelivered($order));
        self::assertSame($status, $order->payment_status);
    }

    public static function unpaidStatuses(): array
    {
        return array_map(fn ($status) => [$status], [PaymentStatus::PENDING, PaymentStatus::AWAITING_CONFIRMATION,
            PaymentStatus::PENDING_APPROVAL, PaymentStatus::FAILED, PaymentStatus::REFUNDED, PaymentStatus::PARTIAL_REFUND]);
    }

    public function test_test_delivery_cannot_award_even_if_payment_status_is_paid(): void
    {
        $earning = \Mockery::mock(LoyaltyEarningInterface::class);
        $allocations = \Mockery::mock(LoyaltyAllocationInterface::class);
        $earning->shouldNotReceive('awardDeliveredItems');
        $allocations->shouldNotReceive('forOrder');
        $order = new Order(['payment_status' => PaymentStatus::PAID]);
        (new AwardDeliveredOrderLoyalty($earning, $allocations))->handle(new OrderDelivered($order, true));
        self::assertSame(PaymentStatus::PAID, $order->payment_status);
    }

    public function test_an_old_queued_delivery_without_new_metadata_still_respects_payment_gate(): void
    {
        $earning = \Mockery::mock(LoyaltyEarningInterface::class);
        $allocations = \Mockery::mock(LoyaltyAllocationInterface::class);
        $earning->shouldNotReceive('awardDeliveredItems');
        $allocations->shouldNotReceive('forOrder');
        $reflection = new \ReflectionClass(OrderDelivered::class);
        $event = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('order')->setValue($event, new Order(['payment_status' => PaymentStatus::PENDING]));
        (new AwardDeliveredOrderLoyalty($earning, $allocations))->handle($event);
        self::assertFalse(isset($event->isTest));
    }

    public static function sellerSnapshots(): array
    {
        return [[null], [17], [42]];
    }

    #[DataProvider('sellerSnapshots')]
    public function test_paid_non_test_delivery_still_reaches_the_earning_service(?int $seller): void
    {
        $earning = \Mockery::mock(LoyaltyEarningInterface::class);
        $allocations = \Mockery::mock(LoyaltyAllocationInterface::class);
        $allocations->shouldReceive('forOrder')->once()->with(1, 2)->andReturn([]);
        $order = (new Order)->forceFill(['id' => 2, 'tenant_id' => 1, 'user_id' => 3, 'currency_id' => 4,
            'payment_status' => PaymentStatus::PAID, 'is_guest_checkout' => 0]);
        $order->setRelation('user', new User(['is_guest' => 0]));
        $item = (new OrderItem)->forceFill(['id' => 7, 'quantity' => 1, 'vendor_id' => $seller,
            'unit_price' => '100.00', 'line_total' => '100.00', 'tax_amount' => '0.00', 'unit_discount' => '0.00']);
        $product = new Product(['vendor_id' => 999]);
        $product->setRelation('categories', new Collection);
        $item->setRelation('product', $product);
        $order->setRelation('items', new Collection([$item]));
        $earning->shouldReceive('awardDeliveredItems')->once()->with(\Mockery::on(fn ($data) => $data->tenantId === 1 && $data->orderId === 2 && $data->userId === 3
            && count($data->items) === 1 && $data->items[0]->orderItemId === 7
            && $data->items[0]->vendorId === $seller
            && $data->sourceEventKey === 'order-delivered:2'))->andReturn(new AwardResult(0, null, null, []));
        (new AwardDeliveredOrderLoyalty($earning, $allocations))->handle(new OrderDelivered($order));
        self::assertSame(PaymentStatus::PAID, $order->payment_status);
    }
}
