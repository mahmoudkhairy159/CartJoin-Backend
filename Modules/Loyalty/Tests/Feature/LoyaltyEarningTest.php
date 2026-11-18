<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Contracts\LoyaltyEarningInterface;
use Modules\Loyalty\App\DTOs\DeliveredOrderData;
use Modules\Loyalty\App\DTOs\DeliveredOrderItemData;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyTransaction;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Delivered-item earning: per-item allocation, floor rounding, exclusion,
 * and idempotency on replay. Constitution Principle VII + spec US1.
 */
final class LoyaltyEarningTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_delivered_item_earns_points_with_lot(): void
    {
        [$tenant, , , $version, $user, $account] = $this->loyaltyFixture();

        $service = app(LoyaltyEarningInterface::class);
        $result = $service->awardDeliveredItems(new DeliveredOrderData(
            tenantId: $tenant->id,
            orderId: 1001,
            userId: $user->id,
            currencyId: 1,
            items: [
                new DeliveredOrderItemData(
                    orderItemId: 5001, productId: null, categoryId: null,
                    brandId: null, vendorId: null, quantity: 2,
                    unitPrice: '50.00', lineTotal: '100.00',
                ),
            ],
            sourceEventKey: 'order-delivered:1001',
        ));

        $this->assertSame(100, $result->pointsAwarded);
        $this->assertFalse($result->wasReplay);

        $account->refresh();
        $this->assertSame(100, (int) $account->points_balance);

        // Exactly one credit transaction + one lot per eligible item.
        $txs = LoyaltyTransaction::query()
            ->where('loyalty_account_id', $account->id)->get();
        $this->assertCount(1, $txs);
        $this->assertSame(LoyaltyTransactionType::PURCHASE_EARN, $txs->first()->type);

        $lots = LoyaltyPointLot::query()
            ->where('loyalty_account_id', $account->id)->get();
        $this->assertCount(1, $lots);
    }

    public function test_replaying_delivery_event_is_idempotent(): void
    {
        [$tenant, , , , $user, $account] = $this->loyaltyFixture();
        $service = app(LoyaltyEarningInterface::class);
        $data = new DeliveredOrderData(
            tenantId: $tenant->id, orderId: 2002, userId: $user->id, currencyId: 1,
            items: [new DeliveredOrderItemData(6001, null, null, null, null, 1, '10.00', '10.00')],
            sourceEventKey: 'order-delivered:2002',
        );

        $first = $service->awardDeliveredItems($data);
        $second = $service->awardDeliveredItems($data);

        $this->assertSame(10, $first->pointsAwarded);
        $this->assertTrue($second->wasReplay);
        $this->assertSame(0, $second->pointsAwarded);

        $account->refresh();
        $this->assertSame(10, (int) $account->points_balance);

        $txCount = LoyaltyTransaction::query()
            ->where('loyalty_account_id', $account->id)->count();
        $this->assertSame(1, $txCount);
    }

    public function test_floor_rounding_applies(): void
    {
        [$tenant, , , , $user, $account] = $this->loyaltyFixture();
        $service = app(LoyaltyEarningInterface::class);

        // Spend of 0.99 with 1:1 ratio → floor(0.99) = 0 points.
        $result = $service->awardDeliveredItems(new DeliveredOrderData(
            tenantId: $tenant->id, orderId: 3003, userId: $user->id, currencyId: 1,
            items: [new DeliveredOrderItemData(7001, null, null, null, null, 1, '0.99', '0.99')],
            sourceEventKey: 'order-delivered:3003',
        ));

        $this->assertSame(0, $result->pointsAwarded);
        $account->refresh();
        $this->assertSame(0, (int) $account->points_balance);
    }

    public function test_empty_or_excluded_delivery_cannot_receive_a_first_order_bonus(): void
    {
        [$tenant, , , , , $account] = $this->loyaltyFixture(versionOverrides: [
            'first_order_bonus_enabled' => 1, 'first_order_bonus_points' => 25, 'excluded_vendor_ids' => [17],
        ]);
        $earning = app(LoyaltyEarningInterface::class);
        $empty = $earning->awardDeliveredItems(new DeliveredOrderData($tenant->id, 9701, $account->user_id, 1, [], isFirstOrder: true));
        $excluded = $earning->awardDeliveredItems(new DeliveredOrderData($tenant->id, 9702, $account->user_id, 1,
            [new DeliveredOrderItemData(9901, null, null, null, 17, 1, '100.00', '100.00')], isFirstOrder: true));
        self::assertSame(0, $empty->pointsAwarded);
        self::assertSame(0, $excluded->pointsAwarded);
        self::assertSame(0, $account->fresh()->points_balance);
    }
}
