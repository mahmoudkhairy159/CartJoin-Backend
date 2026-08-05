<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Contracts\LoyaltyRefundInterface;
use Modules\Loyalty\App\DTOs\RefundItemData;
use Modules\Loyalty\App\DTOs\SuccessfulRefundData;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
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
        [$tenant, , , , $user, $account] = $this->loyaltyFixture(accountBalance: 0);

        // Seed an earn transaction tied to an order so reversal has a target.
        \Modules\Loyalty\App\Models\LoyaltyTransaction::query()->create([
            'tenant_id' => $tenant->id, 'public_id' => (string) \Illuminate\Support\Str::uuid(),
            'loyalty_account_id' => $account->id, 'type' => LoyaltyTransactionType::PURCHASE_EARN->value,
            'points' => 200, 'balance_before' => 0, 'balance_after' => 200,
            'idempotency_key' => 'earn:1', 'source_event_key' => 'earn:s:1',
            'reference_type' => 'order', 'reference_id' => 5001,
            'effective_at' => now(),
        ]);
        $account->update(['points_balance' => 200, 'qualifying_points' => 200]);

        // Seed a consumed redemption so restore ratio can be computed.
        \Modules\Loyalty\App\Models\OrderLoyaltyRedemption::query()->create([
            'tenant_id' => $tenant->id, 'public_id' => (string) \Illuminate\Support\Str::uuid(),
            'order_id' => 5001, 'loyalty_account_id' => $account->id, 'reservation_id' => 1,
            'redemption_transaction_id' => null, 'program_version_id' => null, 'currency_id' => 1,
            'points' => 100, 'value_minor' => '100.00', 'status' => 1,
        ]);

        $service = app(LoyaltyRefundInterface::class);
        $data = new SuccessfulRefundData(
            tenantId: $tenant->id, orderId: 5001, refundId: 7001, currencyId: 1,
            items: [new RefundItemData(8001, 5001, 1, '100.00', '0.00')],
            refundAmount: '100.00', sourceEventKey: 'refund:7001',
        );

        $first = $service->applySuccessfulRefund($data);
        $second = $service->applySuccessfulRefund($data);

        $this->assertFalse($first->wasReplay);
        $this->assertTrue($second->wasReplay);
    }
}
