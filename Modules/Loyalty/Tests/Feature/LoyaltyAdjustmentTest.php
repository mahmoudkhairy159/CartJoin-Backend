<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Contracts\LoyaltyAdjustmentServiceInterface;
use Modules\Loyalty\App\Contracts\LoyaltyCheckoutInterface;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Enums\LoyaltyAdjustmentStatus;
use Modules\Loyalty\App\Exceptions\LoyaltyStateConflictException;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Maker-checker adjustment flow: below-threshold posts immediately; above-
 * threshold requires a different checker; self-approval rejected. US5.
 */
final class LoyaltyAdjustmentTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_below_threshold_posts_immediately(): void
    {
        [$tenant, , , , , $account] = $this->loyaltyFixture();
        $service = app(LoyaltyAdjustmentServiceInterface::class);

        // Fixture threshold = 100; 50 is below → posts immediately.
        $result = $service->submit($tenant->id, 1, $account->public_id, [
            'points' => 50, 'reason_code' => 1, 'explanation' => 'service recovery',
            'idempotency_key' => 'adj:1',
        ]);

        $this->assertSame(LoyaltyAdjustmentStatus::POSTED->key(), $result['status']);
        $account->refresh();
        $this->assertSame(50, (int) $account->points_balance);
    }

    public function test_manual_debit_preserves_hold_backing_and_reduces_unreserved_lots(): void
    {
        [$tenant, $currency, , , $customer, $account] = $this->loyaltyFixture();
        $adjustments = app(LoyaltyAdjustmentServiceInterface::class);
        $adjustments->submit($tenant->id, 1, $account->public_id, [
            'points' => 100, 'reason_code' => 1, 'explanation' => 'Opening balance', 'idempotency_key' => 'fixture-opening',
        ]);
        $checkout = app(LoyaltyCheckoutInterface::class);
        $preview = $checkout->preview($tenant->id, $customer->id, 77, $currency->id, 80, '10.00');
        $checkout->reserve($tenant->id, $customer->id, 77, $currency->id, 80, '10.00', 'hold', $preview->policyChecksum);

        $adjustments->submit($tenant->id, 1, $account->public_id, [
            'points' => -20, 'reason_code' => 1, 'explanation' => 'Correct balance', 'idempotency_key' => 'safe-debit',
        ]);
        self::assertSame(80, $account->fresh()->points_balance);
        self::assertSame(80, (int) LoyaltyPointLot::where('loyalty_account_id', $account->id)->sum('remaining_points'));
        $this->expectException(LoyaltyStateConflictException::class);
        $adjustments->submit($tenant->id, 1, $account->public_id, [
            'points' => -1, 'reason_code' => 1, 'explanation' => 'Would debit held points', 'idempotency_key' => 'unsafe-debit',
        ]);
    }

    public function test_above_threshold_requires_different_checker(): void
    {
        [$tenant, , , , , $account] = $this->loyaltyFixture();
        $service = app(LoyaltyAdjustmentServiceInterface::class);

        $submit = $service->submit($tenant->id, 1, $account->public_id, [
            'points' => 200, 'reason_code' => 1, 'explanation' => 'large credit',
            'idempotency_key' => 'adj:2',
        ]);
        $this->assertSame(LoyaltyAdjustmentStatus::PENDING->key(), $submit['status']);

        // Self-approval must be rejected.
        try {
            $service->approve($tenant->id, 1, $submit['public_id'], 'self approve');
            $this->fail('Self-approval should have been rejected.');
        } catch (LoyaltyStateConflictException) {
            // expected
        }

        // A different checker approves.
        $approved = $service->approve($tenant->id, 2, $submit['public_id'], 'checker ok');
        $this->assertSame(LoyaltyAdjustmentStatus::POSTED->key(), $approved['status']);
        $account->refresh();
        $this->assertSame(200, (int) $account->points_balance);
    }
}
