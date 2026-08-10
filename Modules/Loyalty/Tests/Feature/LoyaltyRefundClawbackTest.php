<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Modules\Loyalty\App\Contracts\LoyaltyRefundInterface;
use Modules\Loyalty\App\DTOs\RefundItemData;
use Modules\Loyalty\App\DTOs\SuccessfulRefundData;
use Modules\Loyalty\App\Enums\LoyaltyReservationStatus;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Models\LoyaltyRedemptionReservation;
use Modules\Loyalty\App\Models\LoyaltyReservationAllocation;
use Modules\Loyalty\App\Models\LoyaltyTransaction;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemption;
use Modules\Loyalty\App\Models\OrderLoyaltyRedemptionAllocation;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Refund compensation: earned-point reversal, duplicate-event idempotency.
 * US3.
 */
final class LoyaltyRefundClawbackTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_replay_refund_event_is_idempotent(): void
    {
        [$tenant, , , $version, $user, $account] = $this->loyaltyFixture(accountBalance: 0);

        // Seed an earn transaction tied to an order so reversal has a target.
        $earnTransaction = LoyaltyTransaction::query()->create([
            'tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(),
            'loyalty_account_id' => $account->id, 'type' => LoyaltyTransactionType::PURCHASE_EARN->value,
            'points' => 200, 'balance_before' => 0, 'balance_after' => 200,
            'idempotency_key' => 'earn:1', 'source_event_key' => 'earn:s:1',
            'program_version_id' => $version->id,
            'reference_type' => 'order_item', 'reference_id' => 5001,
            'effective_at' => now(),
        ]);
        $account->update(['points_balance' => 200, 'qualifying_points' => 200]);
        $pointLot = LoyaltyPointLot::query()->create([
            'tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(),
            'loyalty_account_id' => $account->id, 'source_transaction_id' => $earnTransaction->id,
            'program_version_id' => $version->id, 'original_points' => 200,
            'remaining_points' => 100, 'reserved_points' => 0, 'earned_at' => now(),
            'expires_at' => now()->addYear(), 'status' => 1, 'lock_version' => 0,
        ]);

        $reservation = LoyaltyRedemptionReservation::query()->create([
            'tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(),
            'loyalty_account_id' => $account->id, 'cart_id' => 4001, 'order_id' => 5001,
            'program_version_id' => $version->id, 'currency_id' => 1,
            'requested_points' => 100, 'reserved_points' => 100, 'value_minor' => 10000,
            'status' => LoyaltyReservationStatus::CONSUMED->value,
            'idempotency_key' => 'reservation:5001', 'expires_at' => now()->addHour(),
        ]);
        $redemption = OrderLoyaltyRedemption::query()->create([
            'tenant_id' => $tenant->id, 'public_id' => (string) Str::uuid(),
            'order_id' => 5001, 'loyalty_account_id' => $account->id, 'reservation_id' => $reservation->id,
            'redemption_transaction_id' => null, 'program_version_id' => $version->id, 'currency_id' => 1,
            'points' => 100, 'value_minor' => 10000, 'status' => 1,
        ]);
        LoyaltyReservationAllocation::query()->create([
            'tenant_id' => $tenant->id, 'reservation_id' => $reservation->id,
            'point_lot_id' => $pointLot->id, 'points' => 100, 'restored_points' => 0,
        ]);
        OrderLoyaltyRedemptionAllocation::query()->create([
            'tenant_id' => $tenant->id, 'order_loyalty_redemption_id' => $redemption->id,
            'order_item_id' => 5001, 'vendor_id' => null, 'points' => 100,
            'value_minor' => 10000, 'restored_points' => 0, 'restored_value_minor' => 0,
            'original_quantity' => 1, 'restored_quantity' => 0, 'allocation_order' => 1,
        ]);

        $service = app(LoyaltyRefundInterface::class);
        $data = new SuccessfulRefundData(
            tenantId: $tenant->id, orderId: 5001, refundId: 7001, currencyId: 1,
            items: [new RefundItemData(8001, 5001, 1, 1, '100.00', '0.00')],
            refundAmount: '100.00', sourceEventKey: 'refund:7001',
        );

        $first = $service->applySuccessfulRefund($data);
        $second = $service->applySuccessfulRefund($data);

        $this->assertFalse($first->wasReplay);
        $this->assertTrue($second->wasReplay);
    }
}
