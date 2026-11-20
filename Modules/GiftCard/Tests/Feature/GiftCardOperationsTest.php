<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\GiftCard\App\Contracts\GiftCardOperationsInterface;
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
