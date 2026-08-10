<?php

declare(strict_types=1);

namespace Modules\Loyalty\Tests\Unit;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Loyalty\App\Enums\LoyaltyTransactionType;
use Modules\Loyalty\App\Models\LoyaltyPointLot;
use Modules\Loyalty\App\Services\LoyaltyLedgerService;
use Modules\Loyalty\Tests\CreatesLoyaltyFixtures;
use Tests\TestCase;

/**
 * Ledger invariants: signed entries, balance-before/after consistency, lot
 * creation on credits, and idempotency on duplicate keys.
 */
final class LoyaltyLedgerServiceTest extends TestCase
{
    use CreatesLoyaltyFixtures, RefreshDatabase;

    public function test_credit_posts_signed_positive_and_creates_lot(): void
    {
        [$tenant, , $program, $version, , $account] = $this->loyaltyFixture();

        $service = app(LoyaltyLedgerService::class);
        $tx = $service->post(
            tenantId: $tenant->id,
            accountId: $account->id,
            type: LoyaltyTransactionType::PURCHASE_EARN,
            signedPoints: 100,
            idempotencyKey: 'test:credit:1',
            sourceEventKey: 'test:source:1',
            programVersionId: $version->id,
        );

        $this->assertSame(100, $tx->points);
        $this->assertSame(0, $tx->balance_before);
        $this->assertSame(100, $tx->balance_after);
        $this->assertTrue($tx->type->isCredit());

        $account->refresh();
        $this->assertSame(100, (int) $account->points_balance);
        $this->assertSame(100, (int) $account->lifetime_points_earned);

        // A lot must have been created for the credit.
        $lot = LoyaltyPointLot::query()->where('source_transaction_id', $tx->id)->first();
        $this->assertNotNull($lot);
        $this->assertSame(100, (int) $lot->original_points);
        $this->assertSame(100, (int) $lot->remaining_points);
    }

    public function test_debit_posts_signed_negative(): void
    {
        [$tenant, , , $version, , $account] = $this->loyaltyFixture(accountBalance: 500);

        $service = app(LoyaltyLedgerService::class);
        $tx = $service->post(
            tenantId: $tenant->id,
            accountId: $account->id,
            type: LoyaltyTransactionType::REDEMPTION_DEBIT,
            signedPoints: -200,
            idempotencyKey: 'test:debit:1',
            programVersionId: $version->id,
        );

        $this->assertSame(-200, $tx->points);
        $this->assertSame(500, $tx->balance_before);
        $this->assertSame(300, $tx->balance_after);
        $this->assertFalse($tx->type->isCredit());

        $account->refresh();
        $this->assertSame(300, (int) $account->points_balance);
    }

    public function test_duplicate_idempotency_key_returns_prior_entry(): void
    {
        [$tenant, , , $version, , $account] = $this->loyaltyFixture();

        $service = app(LoyaltyLedgerService::class);
        $first = $service->post(
            tenantId: $tenant->id, accountId: $account->id,
            type: LoyaltyTransactionType::MANUAL_CREDIT, signedPoints: 50,
            idempotencyKey: 'dup:key', programVersionId: $version->id,
        );
        $second = $service->post(
            tenantId: $tenant->id, accountId: $account->id,
            type: LoyaltyTransactionType::MANUAL_CREDIT, signedPoints: 50,
            idempotencyKey: 'dup:key', programVersionId: $version->id,
        );

        $this->assertSame($first->id, $second->id);
        $account->refresh();
        $this->assertSame(50, (int) $account->points_balance);
    }

    public function test_duplicate_source_event_key_returns_prior_entry(): void
    {
        [$tenant, , , $version, , $account] = $this->loyaltyFixture();

        $service = app(LoyaltyLedgerService::class);
        $first = $service->post(
            tenantId: $tenant->id, accountId: $account->id,
            type: LoyaltyTransactionType::PURCHASE_EARN, signedPoints: 30,
            idempotencyKey: 'a:key', sourceEventKey: 'shared:source',
            programVersionId: $version->id,
        );
        $second = $service->post(
            tenantId: $tenant->id, accountId: $account->id,
            type: LoyaltyTransactionType::PURCHASE_EARN, signedPoints: 30,
            idempotencyKey: 'b:key', sourceEventKey: 'shared:source',
            programVersionId: $version->id,
        );

        $this->assertSame($first->id, $second->id);
        $account->refresh();
        $this->assertSame(30, (int) $account->points_balance);
    }

    public function test_ledger_entries_are_immutable(): void
    {
        $this->expectException(\LogicException::class);

        [$tenant, , , $version, , $account] = $this->loyaltyFixture();
        $service = app(LoyaltyLedgerService::class);
        $tx = $service->post(
            tenantId: $tenant->id, accountId: $account->id,
            type: LoyaltyTransactionType::MANUAL_CREDIT, signedPoints: 10,
            idempotencyKey: 'imm:1', programVersionId: $version->id,
        );
        $tx->update(['points' => 999]);
    }
}
