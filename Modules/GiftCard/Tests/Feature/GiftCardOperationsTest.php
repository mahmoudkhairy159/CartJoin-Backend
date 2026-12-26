<?php

declare(strict_types=1);

namespace Modules\GiftCard\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Modules\GiftCard\App\Contracts\GiftCardOperationsInterface;
use Modules\GiftCard\App\Contracts\GiftCardOperationsRepositoryInterface;
use Modules\GiftCard\App\Contracts\GiftCardServiceInterface;
use Modules\GiftCard\App\Enums\GiftCardReservationStatus;
use Modules\GiftCard\App\Enums\GiftCardTransactionType;
use Modules\GiftCard\App\Jobs\ExportGiftCardsJob;
use Modules\GiftCard\App\Models\GiftCard;
use Modules\GiftCard\App\Services\GiftCardExportService;
use Modules\GiftCard\App\Services\GiftCardReconciliationRunService;
use Modules\GiftCard\App\Services\GiftCardReconciliationService;
use Modules\GiftCard\App\Services\GiftCardSecurityService;
use Modules\GiftCard\Tests\CreatesGiftCardFixtures;
use Modules\Order\App\Enums\PaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\User\App\Models\User;
use Tests\TestCase;

final class GiftCardOperationsTest extends TestCase
{
    use CreatesGiftCardFixtures, RefreshDatabase;

    public function test_owned_card_history_only_includes_the_card_tenants_ledger(): void
    {
        $card = $this->giftCardFixture();
        $other = $this->giftCardFixture();
        $buyer = User::factory()->create(['tenant_id' => $card->tenant_id]);
        $card->update(['owner_user_id' => $buyer->id]);
        foreach ([$card->tenant_id, $other->tenant_id] as $tenantId) {
            DB::table('gift_card_transactions')->insert([
                'tenant_id' => $tenantId, 'gift_card_id' => $card->id, 'currency_id' => $card->currency_id,
                'entry_type' => GiftCardTransactionType::COMPENSATORY_CREDIT->value, 'amount' => '100.00',
                'balance_before' => '0.00', 'balance_after' => '100.00',
            ]);
        }

        $owned = app(GiftCardServiceInterface::class)->showOwned($card->tenant_id, $buyer->id, $card->public_id);
        self::assertSame([$card->tenant_id], $owned->transactions->pluck('tenant_id')->all());
        self::assertSame($card->currency_id, $owned->currency->id);
    }

    public function test_a_mismatched_export_worker_cannot_finish_or_fail_another_actors_export(): void
    {
        Queue::fake();
        Storage::fake('local');
        $tenantId = (int) $this->giftCardFixture()->tenant_id;
        $exports = app(GiftCardExportService::class);
        $publicId = $exports->queue($tenantId, 42);
        $job = new ExportGiftCardsJob($tenantId, 43, $publicId);
        try {
            app()->call([$job, 'handle']);
            self::fail('A job belonging to another actor must not write a private export.');
        } catch (LogicException $exception) {
            $job->failed($exception);
        }
        self::assertSame('queued', $exports->status($tenantId, 42, $publicId)['status']);
        Storage::disk('local')->assertMissing(GiftCardExportService::path($tenantId, $publicId));

        $job = new ExportGiftCardsJob($tenantId, 42, $publicId);
        app()->call([$job, 'handle']);
        $job->failed(null);
        self::assertSame('succeeded', $exports->status($tenantId, 42, $publicId)['status']);
        Storage::disk('local')->assertExists(GiftCardExportService::path($tenantId, $publicId));
    }

    public function test_reconciliation_reads_one_batch_of_orders_without_queries_per_debit_or_hold(): void
    {
        $card = $this->giftCardFixture();
        DB::table('gift_card_transactions')->insert([
            'tenant_id' => $card->tenant_id, 'gift_card_id' => $card->id, 'currency_id' => $card->currency_id,
            'entry_type' => GiftCardTransactionType::COMPENSATORY_CREDIT->value, 'amount' => '100.00',
            'balance_before' => '0.00', 'balance_after' => '100.00',
        ]);
        $service = app(GiftCardReconciliationService::class);
        $counts = [];
        foreach (range(1, 12) as $index) {
            $this->redeemOneUnit($card, $index);
            if ($index !== 1 && $index !== 12) {
                continue;
            }

            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $findings = iterator_to_array($service->observations((int) $card->tenant_id), false);
                $counts[$index] = count(DB::getQueryLog());
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
            self::assertSame([], $findings);
        }
        self::assertSame($counts[1], $counts[12], 'One order vs twelve in the same reconciliation batch');

        $other = $this->giftCardFixture();
        $last = DB::table('order_gift_card_redemptions')->where('gift_card_id', $card->id)->latest('id')->first();
        DB::table('orders')->where('id', $last->order_id)->update(['tenant_id' => $other->tenant_id]);
        DB::table('order_gift_card_redemptions')->where('id', $last->id)->update(['gift_card_transaction_id' => null]);
        $rules = array_column(iterator_to_array($service->observations((int) $card->tenant_id), false), 'rule');
        self::assertSame([
            'redemption_transaction_link_mismatch', 'redemption_without_matching_debit',
            'redemption_order_scope_mismatch', 'consumed_reservation_redemption_mismatch',
        ], $rules);
    }

    public function test_delayed_worker_cannot_resurrect_failed_or_pruned_private_exports(): void
    {
        Queue::fake();
        Storage::fake('local');
        $tenantId = (int) $this->giftCardFixture()->tenant_id;
        $exports = app(GiftCardExportService::class);
        $success = $exports->queue($tenantId, 42);
        $failed = $exports->queue($tenantId, 42);
        $worker = new ExportGiftCardsJob($tenantId, 42, $success);
        app()->call([$worker, 'handle']);
        $failedWorker = new ExportGiftCardsJob($tenantId, 42, $failed);
        $failedWorker->failed(null);
        app()->call([$failedWorker, 'handle']);
        self::assertSame('failed', $exports->status($tenantId, 42, $failed)['status']);
        Storage::disk('local')->assertMissing(GiftCardExportService::path($tenantId, $failed));

        $this->travel(8)->days();
        $exports->prune($tenantId);
        $this->assertDatabaseCount('gift_card_exports', 0);
        app()->call([$worker, 'handle']);
        $this->assertDatabaseCount('gift_card_exports', 0);
        Storage::disk('local')->assertMissing(GiftCardExportService::path($tenantId, $success));
    }

    private function redeemOneUnit(GiftCard $card, int $index): void
    {
        $order = Order::factory()->create([
            'tenant_id' => $card->tenant_id, 'currency_id' => $card->currency_id,
            'gift_card_total' => '1.00', 'payment_status' => PaymentStatus::PAID->value,
        ]);
        $keys = ['tenant_id' => $card->tenant_id, 'currency_id' => $card->currency_id, 'gift_card_id' => $card->id];
        $debit = DB::table('gift_card_transactions')->insertGetId($keys + [
            'type' => 2, 'entry_type' => GiftCardTransactionType::REDEMPTION_DEBIT->value, 'amount' => '-1.00',
            'balance_before' => 101 - $index, 'balance_after' => 100 - $index,
        ]);
        DB::table('order_gift_card_redemptions')->insert($keys + [
            'order_id' => $order->id, 'gift_card_transaction_id' => $debit, 'amount_used' => '1.00',
        ]);
        DB::table('gift_card_reservations')->insert($keys + [
            'order_id' => $order->id, 'consumption_transaction_id' => $debit, 'amount' => '1.00',
            'status' => GiftCardReservationStatus::CONSUMED->value, 'idempotency_key' => 'hold-'.$index, 'expires_at' => now(),
        ]);
        $card->update(['current_balance' => 100 - $index]);
    }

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
