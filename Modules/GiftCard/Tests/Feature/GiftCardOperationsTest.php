<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\GiftCard\App\Contracts\GiftCardOperationsInterface;
use Modules\GiftCard\App\Contracts\GiftCardOperationsRepositoryInterface;
use Modules\GiftCard\App\Services\GiftCardReconciliationRunService;
use Modules\GiftCard\App\Services\GiftCardSecurityService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Tests\TestCase;

final class GiftCardOperationsTest extends TestCase
{
    use CreatesGiftCardFixtures, RefreshDatabase;

    public function test_run_persists_scoped_card_findings_for_later_review(): void
    {
        $first = $this->giftCardFixture('10.00');
        $second = $this->giftCardFixture('20.00');
        $runs = app(GiftCardReconciliationRunService::class);
        $operations = app(GiftCardOperationsInterface::class);
        $run = $runs->scheduled((int) $first->tenant_id, now('UTC')->toDateString());

        $runs->run((int) $first->tenant_id, $run->public_id);
        $runs->run((int) $first->tenant_id, $run->public_id);

        $snapshot = $operations->run((int) $first->tenant_id, $run->public_id, []);
        $this->assertSame('succeeded', $snapshot['status']);
        $this->assertSame(1, $snapshot['cards_checked']);
        $this->assertSame(['cached_balance_diverges_from_ledger'], array_column($snapshot['findings']['items'], 'rule'));
        $this->assertSame([], $operations->legacyReconciliation((int) $second->tenant_id));
        $this->assertSame($first->public_id, $operations->legacyReconciliation((int) $first->tenant_id)[0]['public_id']);
    }

    public function test_case_notification_keys_are_per_recipient_and_sequence_and_findings_cannot_cross_stores(): void
    {
        $card = $this->giftCardFixture();
        $tenantId = (int) $card->tenant_id;
        $other = $this->giftCardFixture();
        $runs = app(GiftCardReconciliationRunService::class);
        $run = $runs->scheduled($tenantId, now()->toDateString());
        $runs->run($tenantId, $run->public_id);
        $repository = app(GiftCardOperationsRepositoryInterface::class);
        $case = $repository->cases($tenantId)->sole();
        self::assertTrue($repository->reserveNotification($case, 1, 'tenant_admin', 5));
        self::assertFalse($repository->reserveNotification($case, 1, 'tenant_admin', 5));
        self::assertTrue($repository->reserveNotification($case, 1, 'admin', 5));
        self::assertTrue($repository->reserveNotification($case, 2, 'tenant_admin', 5));
        $this->assertDatabaseCount('gift_card_case_notifications', 3);

        $unrelated = $runs->scheduled((int) $other->tenant_id, now()->toDateString());
        try {
            $repository->storeFinding($unrelated, $case, []);
            self::fail('A finding cannot belong to another store’s run.');
        } catch (LogicException) {
            $this->assertDatabaseMissing('gift_card_reconciliation_findings', ['run_id' => $unrelated->id]);
        }
    }

    public function test_proof_event_is_recorded_once_after_rollback_and_retention_stays_scoped(): void
    {
        $card = $this->giftCardFixture();
        $other = $this->giftCardFixture();
        $security = app(GiftCardSecurityService::class);
        $this->travelTo(now()->subDays(30));
        DB::beginTransaction();
        try {
            $security->recordProof((int) $card->tenant_id, null, null, 'validate', 'rejected');
            $this->assertDatabaseCount('gift_card_proof_events', 0);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('gift_card_proof_events', 1);
        $security->recordProof((int) $other->tenant_id, null, null, 'validate', 'rejected');
        $this->travelBack();
        $security->recordProof((int) $card->tenant_id, null, null, 'apply', 'accepted');
        $security->scan((int) $card->tenant_id);
        $this->assertDatabaseCount('gift_card_proof_events', 2);
        $this->assertDatabaseHas('gift_card_proof_events', ['tenant_id' => $card->tenant_id, 'outcome' => 'accepted']);
        $this->assertDatabaseHas('gift_card_proof_events', ['tenant_id' => $other->tenant_id, 'outcome' => 'rejected']);
    }

    public function test_security_signals_keep_only_allowlisted_evidence_and_deduplicate_replays(): void
    {
        $card = $this->giftCardFixture();
        $tenantId = (int) $card->tenant_id;
        $security = app(GiftCardSecurityService::class);
        $evidence = ['card_public_id' => $card->public_id, 'event_id' => 42, 'code' => 'sensitive input'];

        $security->recordSignal($tenantId, 'purchase_reversal', 'card:'.$card->public_id, $evidence);
        $security->recordSignal($tenantId, 'purchase_reversal', 'card:'.$card->public_id, $evidence);
        $rows = app(GiftCardOperationsInterface::class)->cases($tenantId, \Modules\GiftCard\App\Enums\GiftCardCaseKind::SECURITY, []);

        $this->assertCount(1, $rows['items']);
        $this->assertSame('open', $rows['items'][0]['status']);
        $this->assertSame(['event_id' => 42, 'card_public_id' => $card->public_id], $rows['items'][0]['evidence']);
        $this->assertDatabaseCount('gift_card_case_events', 1);
    }
}
