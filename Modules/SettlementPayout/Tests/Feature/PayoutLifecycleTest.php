<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Commission\App\Enums\CommissionRuleType;
use Modules\Commission\App\Enums\CommissionStatus;
use Modules\Commission\App\Models\OrderItemCommission;
use Modules\Currency\App\Models\Currency;
use Modules\SettlementPayout\App\Contracts\AdyenPayoutSandboxServiceInterface;
use Modules\SettlementPayout\App\Contracts\PayoutReconciliationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SellerBalanceServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementGenerationServiceInterface;
use Modules\SettlementPayout\App\Contracts\SettlementPayoutServiceInterface;
use Modules\SettlementPayout\App\DTOs\ManualPayoutData;
use Modules\SettlementPayout\App\DTOs\PayoutEvidenceData;
use Modules\SettlementPayout\App\DTOs\PayoutRecoveryData;
use Modules\SettlementPayout\App\DTOs\SettlementApprovalData;
use Modules\SettlementPayout\App\DTOs\SettlementGenerationData;
use Modules\SettlementPayout\App\DTOs\SettlementPeriod;
use Modules\SettlementPayout\App\Enums\PayoutEventType;
use Modules\SettlementPayout\App\Enums\PayoutEvidenceOutcome;
use Modules\SettlementPayout\App\Enums\PayoutSandboxStatus;
use Modules\SettlementPayout\App\Enums\PayoutStatus;
use Modules\SettlementPayout\App\Enums\SettlementStatus;
use Modules\SettlementPayout\App\Exceptions\IneligibleApprovalException;
use Modules\SettlementPayout\App\Exceptions\InvalidPayoutTransitionException;
use Modules\SettlementPayout\App\Exceptions\PayoutNotAvailableException;
use Modules\SettlementPayout\App\Exceptions\PayoutRecoveryConflictException;
use Modules\SettlementPayout\App\Jobs\ClassifyPayoutReconciliationImport;
use Modules\SettlementPayout\App\Jobs\ProcessAdyenSandboxPayout;
use Modules\SettlementPayout\App\Models\Payout;
use Modules\SettlementPayout\App\Support\AdyenSandboxTransfers;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Contracts\VendorPayoutAccountServiceInterface;
use Modules\Vendor\App\Models\Vendor;
use Modules\Vendor\App\Models\VendorPayoutAccount;
use Tests\TestCase;

/**
 * Backs spec US4 / REQ-058-012..015 — lifecycle transitions, duplicate
 * transfer-reference rejection, atomic settlement paid transition, and
 * terminal non-regression.
 */
class PayoutLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private const BANK_SOURCE = 'RAIL:SOURCE-123';

    private const DESTINATION = 'GB29NWBK60161331926819';

    private SettlementPayoutServiceInterface $service;

    private Tenant $tenant;

    private Vendor $vendor;

    private Currency $currency;

    private Payout $payout;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = $this->app->make(SettlementPayoutServiceInterface::class);

        [$this->tenant, $this->vendor, $this->currency] = $this->seedRelationship();
        $this->payout = $this->createApprovedPayout();
    }

    public function test_pending_to_processing_to_paid(): void
    {
        $processing = $this->startProcessing($this->payout, 'k1');
        $this->assertSame(PayoutStatus::PROCESSING, $processing->status);

        $this->reviewPaid($processing, 'REF-001');
        $paid = $this->service->recordPaid($this->paidData($processing));
        $this->assertSame(PayoutStatus::PAID, $paid->status);
        $this->assertNotNull($paid->paid_at);
        $this->assertSame('REF-001', $paid->transfer_reference);

        // Settlement transitioned to PAID atomically.
        $statement = $this->payout->settlement()->first();
        $this->assertSame(SettlementStatus::PAID, $statement->fresh()->status);
    }

    public function test_suspension_blocks_starting_a_new_transfer(): void
    {
        \DB::table('tenant_vendors')->where(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id])
            ->update(['status' => 3]);

        self::assertFalse($this->service->canProcess($this->payout, 1));
        $this->expectException(IneligibleApprovalException::class);
        $this->startProcessing($this->payout, 'suspended');
    }

    public function test_staff_can_reconcile_a_transfer_started_before_suspension(): void
    {
        $processing = $this->startProcessing($this->payout, 'before-suspension');
        \DB::table('tenant_vendors')->where(['tenant_id' => $this->tenant->id, 'vendor_id' => $this->vendor->id])
            ->update(['status' => 3]);

        $this->reviewPaid($processing, 'REF-SUSPENDED');
        $paid = $this->service->recordPaid($this->paidData($processing));

        self::assertSame(PayoutStatus::PAID, $paid->status);
    }

    public function test_a_posted_debit_after_a_paid_payout_creates_a_seller_receivable(): void
    {
        $clock = CarbonImmutable::now('UTC')->startOfSecond();
        $this->travelTo($clock);

        $payout = $this->startProcessing($this->payout, 'receivable-process');
        $this->reviewPaid($payout, 'RECEIVABLE-PAID');
        $this->service->recordPaid($this->paidData($payout));
        $statement = $payout->settlement()->firstOrFail();
        $this->service->adjust($this->tenant->id, $statement->id, '-25.00', 'Seller balance correction',
            'receivable-adjustment', 1, 'TenantAdmin');

        $end = $clock->addSecond();
        $this->travelTo($end);
        $this->app->make(SettlementGenerationServiceInterface::class)->generate(new SettlementGenerationData(
            $this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod($statement->period_end->utc()->toIso8601String(), $end->toIso8601String(), 'UTC'),
        ));
        $balance = $this->app->make(SellerBalanceServiceInterface::class)->show($this->tenant->id, $this->vendor->id, $this->currency->id);

        self::assertSame('-25.00', $balance['posted_balance']);
        self::assertSame('25.00', $balance['receivable']);
        self::assertSame('0.00', $balance['available_to_payout']);
    }

    public function test_bank_import_replays_reopen_duplicates_and_records_returns_without_moving_money(): void
    {
        Bus::fake([ClassifyPayoutReconciliationImport::class]);
        $payout = $this->startProcessing($this->payout, 'bank-reconciliation-process');
        $this->reviewPaid($payout, 'BANK-TRANSFER-01');
        $paid = $this->service->recordPaid($this->paidData($payout));

        $admin = $this->createFinanceAdmin($this->tenant);
        $url = '/api/tenant/v1/payout-reconciliation';
        $this->getJson($url.'/exceptions')->assertUnauthorized();
        $this->actingAs($this->createFinanceAdmin($this->tenant, 'custom'), 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->getJson($url.'/exceptions')->assertForbidden();
        $this->actingAs($admin, 'tenant-api')->postJson($url.'/imports', [])->assertUnprocessable();

        $transfer = [
            'line_reference' => 'BANK-LINE-01',
            'transfer_reference' => 'BANK-TRANSFER-01',
            'payout_number' => $paid->payout_number,
            'destination_reference' => self::DESTINATION,
            'currency_code' => $this->currency->code,
            'amount' => $paid->amount,
            'occurred_at' => $paid->transferred_at->toIso8601String(),
            'type' => 'transfer',
        ];
        $returned = array_replace($transfer, [
            'line_reference' => 'BANK-LINE-02', 'transfer_reference' => 'BANK-RETURN-01',
            'type' => 'return', 'original_transfer_reference' => 'BANK-TRANSFER-01', 'amount' => '5.00',
        ]);
        $unknown = array_replace($transfer, ['line_reference' => 'BANK-LINE-03', 'transfer_reference' => 'BANK-UNKNOWN-01', 'payout_number' => null]);
        $statement = [
            'bank_account_reference' => self::BANK_SOURCE,
            'statement_reference' => 'BANK-STATEMENT-01',
            'rows' => [$transfer, $returned, $unknown],
        ];

        $day = $paid->transferred_at->copy()->utc();
        $coverage = $url.'/unreconciled-payouts?from='.$day->toDateString().'&to='.$day->copy()->addDay()->toDateString();
        $this->getJson($coverage)->assertOk()->assertJsonPath('data.pagination.total', 1);

        $import = $this->postJson($url.'/imports', $statement)->assertAccepted()->json('data.id');
        $this->postJson($url.'/imports', array_replace($statement, ['rows' => array_reverse($statement['rows'])]))
            ->assertAccepted()->assertJsonPath('data.id', $import);
        $this->postJson($url.'/imports', array_replace($statement, ['rows' => [$transfer]]))->assertConflict();

        $reconciliation = $this->app->make(PayoutReconciliationServiceInterface::class);
        $firstJob = new ClassifyPayoutReconciliationImport($this->tenant->id, $import, 1);
        $firstJob->failed(new \RuntimeException('Bank reconciliation import timed out.'));
        $this->getJson($url.'/imports/'.$import)->assertOk()->assertJsonPath('data.status', 'failed');
        $this->postJson($url.'/imports/'.$import.'/retry')->assertAccepted()->assertJsonPath('data.status', 'queued');
        $firstJob->failed(new \RuntimeException('Late failure from the previous worker.'));
        $firstJob->handle($reconciliation);
        $this->getJson($url.'/imports/'.$import)->assertOk()->assertJsonPath('data.status', 'queued');

        $retriedJob = new ClassifyPayoutReconciliationImport($this->tenant->id, $import, 2);
        $retriedJob->handle($reconciliation);
        $this->getJson($url.'/imports/'.$import)->assertOk()->assertJsonPath('data.status', 'completed');
        $this->getJson($coverage)->assertOk()->assertJsonPath('data.pagination.total', 0);
        $matched = $this->getJson($url.'/imports/'.$import.'/entries?status=2')->assertOk()
            ->assertJsonPath('data.pagination.total', 1)->json('data.data.0');
        self::assertSame($paid->id, $matched['candidate_payout_id']);
        self::assertArrayNotHasKey('destination_reference', $matched);
        $returnEntry = $this->getJson($url.'/exceptions?status=5')->assertOk()
            ->assertJsonPath('data.data.0.candidate_payout_id', $paid->id)->json('data.data.0');
        $this->getJson($url.'/exceptions?status=3')->assertOk()->assertJsonPath('data.data.0.transfer_reference', 'BANK-UNKNOWN-01');

        $copy = array_replace($statement, ['statement_reference' => 'BANK-STATEMENT-02', 'rows' => [$transfer]]);
        $this->postJson($url.'/imports', $copy)->assertAccepted()->assertJsonPath('data.replayed_rows', 1);
        $duplicate = array_replace($transfer, ['line_reference' => 'BANK-LINE-04', 'transfer_reference' => 'BANK-TRANSFER-02']);
        $later = array_replace($statement, ['statement_reference' => 'BANK-STATEMENT-03', 'rows' => [$duplicate]]);
        $laterId = $this->postJson($url.'/imports', $later)->assertAccepted()->json('data.id');
        $reconciliation->process($this->tenant->id, $laterId, 1);
        $this->getJson($url.'/exceptions?status=4')->assertOk()->assertJsonPath('data.pagination.total', 2);
        $entryUrl = $url.'/entries/'.$matched['id'];
        $entry = $this->getJson($entryUrl)->assertOk()->assertJsonPath('data.entry.status_key', 'duplicate')->json('data.entry');
        $this->postJson($entryUrl.'/acknowledge', ['classification_version' => $matched['classification_version'], 'reason' => 'Bank reviewed'])
            ->assertConflict();
        $this->postJson($entryUrl.'/acknowledge', ['classification_version' => $entry['classification_version'], 'reason' => 'Bank reviewed'])
            ->assertOk()->assertJsonPath('data.reviews.0.actor_id', $admin->id);
        $this->getJson($url.'/exceptions?status=4')->assertOk()->assertJsonPath('data.pagination.total', 1);

        self::assertSame(PayoutStatus::PAID, $paid->fresh()->status);
        self::assertSame($paid->amount, $paid->fresh()->amount);
        self::assertSame(SettlementStatus::PAID, $paid->settlement()->firstOrFail()->status);

        $postReturn = $url.'/entries/'.$returnEntry['id'].'/post-return';
        $returnBody = ['classification_version' => $returnEntry['classification_version'], 'reason' => 'Verified the bank credit'];
        $this->postJson($postReturn, $returnBody)->assertConflict();
        $this->actingAs($this->createFinanceAdmin($this->tenant), 'tenant-api');
        $posting = $this->postJson($postReturn, $returnBody)->assertCreated()->assertJsonPath('data.amount', '5.00');
        $this->postJson($postReturn, $returnBody)->assertOk()->assertJsonPath('data.id', $posting->json('data.id'));

        $balances = $this->app->make(SellerBalanceServiceInterface::class);
        $seller = [$this->tenant->id, $this->vendor->id, $this->currency->id];
        self::assertSame('5.00', $balances->show(...$seller)['posted_balance']);
        $original = $paid->settlement()->firstOrFail();
        $end = CarbonImmutable::now('UTC')->startOfSecond()->addSecond();
        $this->travelTo($end);
        $next = $this->app->make(SettlementGenerationServiceInterface::class)->generate(new SettlementGenerationData(
            $this->tenant->id, $this->vendor->id, $this->currency->id,
            new SettlementPeriod($original->period_end->utc()->toIso8601String(), $end->toIso8601String(), 'UTC'),
        ))->settlement;
        self::assertSame('5.00', $next->net_amount);
        self::assertSame('payout_return', $next->lines()->sole()->source_type);
        self::assertSame('5.00', $balances->show(...$seller)['posted_balance']);
    }

    public function test_adyen_sandbox_recovers_lost_responses_and_ignores_stale_confirmations(): void
    {
        Bus::fake([ProcessAdyenSandboxPayout::class]);
        $this->currency->update(['code' => 'EUR']);
        $hmacKey = str_repeat('ab', 32);
        config(['settlementpayout.adyen_sandbox' => [
            'enabled' => true, 'api_key' => 'sandbox-key', 'hmac_key' => $hmacKey,
            'tenant_id' => $this->tenant->id, 'source_account' => 'BA0001', 'transfer_instrument' => 'SE0001',
            'payout_account_id' => $this->payout->vendor_payout_account_id,
            'verification_version' => $this->payout->destination_verification_version,
        ]]);
        $service = $this->app->make(AdyenPayoutSandboxServiceInterface::class);
        $attempt = $service->request($this->tenant->id, $this->payout->id);
        self::assertSame($attempt->id, $service->request($this->tenant->id, $this->payout->id)->id);

        $observation = [
            'id' => 'TR0001', 'reference' => $attempt->reference, 'balanceAccount' => ['id' => 'BA0001'],
            'counterparty' => ['transferInstrumentId' => 'SE0001'], 'category' => 'bank', 'direction' => 'outgoing',
            'amount' => ['currency' => 'EUR', 'value' => $attempt->amount_minor], 'sequenceNumber' => 2, 'status' => 'booked',
        ];
        $sends = 0;
        Http::preventStrayRequests();
        Http::fake([AdyenSandboxTransfers::URL.'/transfers*' => function ($request) use (&$observation, &$sends, $attempt) {
            if ($request->method() === 'POST') {
                $sends++;
                self::assertTrue($request->hasHeader('Idempotency-Key', $attempt->reference));
                self::assertSame($attempt->amount_minor, $request['amount']['value']);

                return Http::failedConnection();
            }

            return Http::response(str_contains($request->url(), 'TR0001') ? $observation : ['data' => [$observation]]);
        }]);
        $service->run($this->tenant->id, $attempt->id, allowSend: true);
        self::assertSame(PayoutSandboxStatus::PENDING, $attempt->fresh()->status);
        $observation['sequenceNumber'] = 3;
        $observation['tracking']['status'] = 'credited';
        $service->run($this->tenant->id, $attempt->id, allowSend: true);
        self::assertSame(PayoutSandboxStatus::CREDITED, $attempt->fresh()->status);
        $observation['sequenceNumber'] = 4;
        $observation['status'] = 'returned';
        $service->run($this->tenant->id, $attempt->id, allowSend: false);
        self::assertSame(PayoutSandboxStatus::RETURNED, $attempt->fresh()->status);
        $observation['sequenceNumber'] = 2;
        $observation['status'] = 'booked';
        $service->run($this->tenant->id, $attempt->id, allowSend: false);
        self::assertSame(PayoutSandboxStatus::RETURNED, $attempt->fresh()->status);
        self::assertSame(1, $sends);
        self::assertSame(PayoutStatus::PENDING, $this->payout->fresh()->status);

        $body = json_encode(['environment' => 'test', 'type' => 'balancePlatform.transfer.updated',
            'data' => ['reference' => $attempt->reference, 'sequenceNumber' => 4]], JSON_THROW_ON_ERROR);
        $url = '/api/webhooks/settlement-payout/adyen-sandbox';
        $headers = ['CONTENT_TYPE' => 'application/json', 'HTTP_PROTOCOL' => 'HmacSHA256',
            'HTTP_HMACSIGNATURE' => base64_encode(hash_hmac('sha256', $body, hex2bin($hmacKey), true))];
        $this->call('POST', $url, [], [], [], $headers, $body.' ')->assertUnauthorized();
        $this->call('POST', $url, [], [], [], $headers, $body)->assertNoContent();
        $this->call('POST', $url, [], [], [], $headers, $body)->assertNoContent();
        $this->assertDatabaseCount('payout_sandbox_notifications', 1);
    }

    public function test_http_paid_workflow_requires_an_idempotent_start_and_independent_evidence_review(): void
    {
        $processor = $this->createFinanceAdmin($this->tenant);
        $reviewer = $this->createFinanceAdmin($this->tenant);
        $unauthorizedReviewer = $this->createFinanceAdmin($this->tenant, 'custom');
        $url = '/api/tenant/v1/payouts/'.$this->payout->id;
        $funding = ['bank_account_reference' => self::BANK_SOURCE];
        $evidence = [
            'outcome' => 'paid',
            'evidence_reference' => 'bank-artifact-'.$this->payout->id,
            'bank_transaction_id' => 'HTTP-TRANSFER-001',
            'amount' => (string) $this->payout->amount,
            'currency_id' => (int) $this->payout->currency_id,
            'destination_reference' => self::DESTINATION,
        ] + $funding;

        $this->actingAs($processor, 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->postJson($url.'/process', $funding)->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->postJson($url.'/process', $funding, ['Idempotency-Key' => 'http-process'])
            ->assertOk()->assertJsonPath('data.action_replayed', false);
        $this->postJson($url.'/process', $funding, ['Idempotency-Key' => 'http-process'])
            ->assertOk()->assertJsonPath('data.action_replayed', true);

        $evidence['transferred_at'] = now()->toIso8601String();
        $this->postJson($url.'/paid', [], ['Idempotency-Key' => 'http-paid'])->assertConflict();
        $this->postJson($url.'/verify-evidence', $evidence, ['Idempotency-Key' => 'http-self-review'])->assertConflict();
        $this->actingAs($unauthorizedReviewer, 'tenant-api')
            ->postJson($url.'/verify-evidence', $evidence, ['Idempotency-Key' => 'http-review'])->assertForbidden();
        $this->actingAs($reviewer, 'tenant-api')
            ->postJson($url.'/verify-evidence', $evidence, ['Idempotency-Key' => 'http-review'])
            ->assertOk()->assertJsonPath('data.evidence_outcome', 'paid')
            ->assertJsonMissingPath('data.processing_bank_fingerprint');
        $this->postJson($url.'/paid', [], ['Idempotency-Key' => 'http-reviewer-paid'])->assertConflict();

        $this->actingAs($processor, 'tenant-api')->postJson($url.'/paid', [], ['Idempotency-Key' => 'http-paid'])
            ->assertOk()->assertJsonPath('data.status', PayoutStatus::PAID->value)
            ->assertJsonPath('data.transfer_reference', 'HTTP-TRANSFER-001');
        $this->assertSame(SettlementStatus::PAID, $this->payout->settlement()->first()->status);
        $this->getJson($url.'/events?per_page=1')->assertOk()
            ->assertJsonPath('data.data.0.event_type', PayoutEventType::PAID->value)
            ->assertJsonPath('data.data.0.actor_id', $processor->id)
            ->assertJsonMissingPath('data.data.0.payload')
            ->assertJsonMissingPath('data.data.0.idempotency_key');
    }

    public function test_legacy_pending_payout_with_inconsistent_statement_cannot_start_processing(): void
    {
        \DB::table('settlements')->where('id', $this->payout->settlement_id)->update(['net_amount' => '301.00']);
        try {
            $this->startProcessing($this->payout, 'invalid-finance');
            self::fail('An inconsistent legacy payout requires financial review.');
        } catch (IneligibleApprovalException $error) {
            self::assertStringContainsString('need financial review', $error->getMessage());
        }
        self::assertSame(PayoutStatus::PENDING, $this->payout->fresh()->status);
    }

    public function test_processing_payout_is_revalidated_before_recording_money_as_paid(): void
    {
        $this->startProcessing($this->payout, 'processing-valid');
        $this->reviewPaid($this->payout, 'INVALID-FINANCE');
        \DB::table('settlements')->where('id', $this->payout->settlement_id)->update(['net_amount' => '301.00']);
        try {
            $this->service->recordPaid($this->paidData($this->payout));
            self::fail('An inconsistent payout cannot be recorded paid.');
        } catch (IneligibleApprovalException $error) {
            self::assertStringContainsString('need financial review', $error->getMessage());
        }
        self::assertSame(PayoutStatus::PROCESSING, $this->payout->fresh()->status);
        self::assertNull($this->payout->fresh()->paid_at);
    }

    public function test_duplicate_transfer_reference_is_rejected(): void
    {
        $this->startProcessing($this->payout, 'k1');
        $this->reviewPaid($this->payout, 'REF-DUP');
        $this->service->recordPaid($this->paidData($this->payout));

        // A second payout for a different settlement reusing the same reference.
        // Last month's, because this month's settlement already has a payout.
        $secondPayout = $this->createApprovedPayout(monthsAgo: 1);
        $this->startProcessing($secondPayout, 'k2');

        $this->expectException(PayoutRecoveryConflictException::class);
        $this->reviewPaid($secondPayout, 'ref-dup');
    }

    public function test_paid_is_terminal_and_cannot_regress(): void
    {
        $this->startProcessing($this->payout, 'k1');
        $this->reviewPaid($this->payout, 'REF-PAID');
        $paid = $this->service->recordPaid($this->paidData($this->payout));

        $this->expectException(InvalidPayoutTransitionException::class);
        // Cancel a paid payout must be refused.
        $this->service->cancel($this->tenant->id, $paid->id, 'cancel-k', 'mistake', 1, 'TenantAdmin');
    }

    public function test_failed_can_retry_to_pending(): void
    {
        $this->startProcessing($this->payout, 'k1');
        $this->service->markOutcomeUnknown($this->tenant->id, $this->payout->id, 'unknown-k', 'Bank request timed out', 1, 'TenantAdmin');
        $this->reviewNonExecution($this->payout);
        $failed = $this->service->fail($this->tenant->id, $this->payout->id, 'k2', 'BANK_ERR', 'returned', 1, 'TenantAdmin');
        $this->assertSame(PayoutStatus::FAILED, $failed->status);

        $retried = $this->service->retry($this->tenant->id, $this->payout->id, 'k3', 1, 'TenantAdmin');
        $this->assertSame(PayoutStatus::PENDING, $retried->status);
    }

    public function test_paid_record_requires_matching_bank_evidence_and_an_independent_reviewer(): void
    {
        $this->startProcessing($this->payout, 'start-review');
        $blockedActions = [
            fn () => $this->service->recordPaid($this->paidData($this->payout)),
            fn () => $this->reviewPaid($this->payout, 'REF-REVIEW', reviewerId: 1),
            fn () => $this->reviewPaid($this->payout, 'REF-REVIEW', bankSource: 'RAIL:UNBOUND-OTHER'),
            fn () => $this->reviewPaid($this->payout, 'REF-REVIEW', destination: 'WRONG-DESTINATION'),
        ];
        foreach ($blockedActions as $action) {
            try {
                $action();
                self::fail('The payout should require independently reviewed and matching evidence.');
            } catch (PayoutRecoveryConflictException) {
                self::assertSame(PayoutStatus::PROCESSING, $this->payout->refresh()->status);
            }
        }

        $this->reviewPaid($this->payout, 'REF-REVIEW');
        try {
            $this->service->recordPaid($this->paidData($this->payout, recorderId: 2));
            self::fail('The reviewer cannot record their own evidence as paid.');
        } catch (PayoutRecoveryConflictException) {
            self::assertSame(PayoutStatus::PROCESSING, $this->payout->refresh()->status);
        }

        self::assertSame(PayoutStatus::PAID, $this->service->recordPaid($this->paidData($this->payout))->status);
    }

    public function test_reprocessing_the_same_request_reports_replay_without_starting_another_transfer_cycle(): void
    {
        $this->startProcessing($this->payout, 'stable-send-key');
        $replay = $this->startProcessing($this->payout, 'stable-send-key');

        self::assertTrue($replay->action_replayed);
        self::assertSame(1, $replay->transfer_cycle);

        $this->expectException(PayoutRecoveryConflictException::class);
        $this->service->markProcessing($this->tenant->id, $this->payout->id, 'stable-send-key', 1, 'TenantAdmin', 'RAIL:DIFFERENT');
    }

    public function test_pending_payout_rejects_an_account_change_even_after_reverification(): void
    {
        $accounts = $this->app->make(VendorPayoutAccountServiceInterface::class);
        $accountId = (int) $this->payout->vendor_payout_account_id;
        $accounts->updateOne(['external_account_reference' => 'changed-beneficiary'], $accountId);
        $account = VendorPayoutAccount::findOrFail($accountId);
        $accounts->verify($accountId, $account->destination_revision, 'changed-owner-review', 1);

        $this->expectException(IneligibleApprovalException::class);
        $this->startProcessing($this->payout, 'reject-changed-destination');
    }

    public function test_hold_and_release(): void
    {
        $held = $this->service->hold($this->tenant->id, $this->payout->id, 'suspicious activity', 'hold-k', 1, 'TenantAdmin');
        $this->assertSame(PayoutStatus::HELD, $held->status);

        $released = $this->service->release($this->tenant->id, $this->payout->id, 'release-k', 1, 'TenantAdmin');
        $this->assertSame(PayoutStatus::PENDING, $released->status);
    }

    public function test_platform_hold_cannot_be_released_or_cancelled_by_tenant_and_release_preserves_unknown_outcome(): void
    {
        $this->startProcessing($this->payout, 'platform-start');
        $held = $this->service->holdForAdmin($this->payout->id, 'Need bank status', 'platform-hold', 20, 'Admin');

        $blockedActions = [
            fn () => $this->service->release($this->tenant->id, $this->payout->id, 'tenant-release', 1, 'TenantAdmin'),
            fn () => $this->service->cancel($this->tenant->id, $this->payout->id, 'tenant-cancel', 'Try again', 1, 'TenantAdmin'),
        ];
        foreach ($blockedActions as $action) {
            try {
                $action();
                self::fail('A tenant cannot remove the platform hold.');
            } catch (PayoutRecoveryConflictException) {
                self::assertSame(PayoutStatus::HELD, $this->payout->refresh()->status);
            }
        }

        $released = $this->service->releaseForAdmin($this->payout->id, 'platform-release', 20, 'Admin');
        self::assertSame(PayoutStatus::OUTCOME_UNKNOWN, $released->status);
        foreach ([$held, $released] as $response) {
            foreach (['vendor', 'settlement', 'currency'] as $relation) {
                self::assertTrue($response->relationLoaded($relation), $relation);
            }
            self::assertSame((int) $response->tenant_id, (int) $response->settlement->tenant_id);
        }

        $this->expectException(PayoutRecoveryConflictException::class);
        $this->service->fail($this->tenant->id, $this->payout->id, 'unsafe-failure', 'TIMEOUT', null, 1, 'TenantAdmin');
    }

    public function test_transfer_is_gated_by_frozen_local_calendar_delay(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-03-03T00:00:00Z'));
        DB::table('tenant_vendor_settlement_settings')->where('tenant_id', $this->tenant->id)->update([
            'payout_delay_days' => 10, 'timezone' => 'America/New_York',
        ]);
        $payout = $this->createApprovedPayout();
        // The March 1 UTC period end is February 28 19:00 local, ten calendar days
        // later crosses spring DST and is March 10 23:00 UTC.
        $available = CarbonImmutable::parse('2026-03-10T23:00:00Z');
        $this->assertTrue($available->equalTo($payout->available_at));
        DB::table('tenant_vendor_settlement_settings')->where('tenant_id', $this->tenant->id)->update(['payout_delay_days' => 0]);

        try {
            $this->startProcessing($payout, 'too-soon');
            $this->fail('The payout must remain pending until its frozen availability.');
        } catch (PayoutNotAvailableException) {
            $this->assertSame(PayoutStatus::PENDING, $payout->refresh()->status);
        }

        $this->travelTo($available);
        $this->startProcessing($payout, 'on-time');
        try {
            $this->reviewPaid($payout, 'REFERENCE', $available->subSecond()->toIso8601String());
            $this->fail('A backdated transfer must be rejected.');
        } catch (PayoutRecoveryConflictException) {
            $this->assertSame(PayoutStatus::PROCESSING, $payout->refresh()->status);
        }
        $this->reviewPaid($payout, 'REFERENCE');
        $this->assertSame(PayoutStatus::PAID, $this->service->recordPaid($this->paidData($payout))->status);
    }

    public function test_cancelled_payout_is_recovered_once_with_append_only_evidence(): void
    {
        $this->service->cancel($this->tenant->id, $this->payout->id, 'cancel-first', 'Cancelled', 1, 'TenantAdmin');
        $url = '/api/tenant/v1/payouts/'.$this->payout->id.'/recover';
        $body = ['vendor_payout_account_id' => $this->payout->vendor_payout_account_id,
            'reason' => 'Bank confirmed no transfer', 'idempotency_key' => 'recover-first'];
        $this->postJson($url, $body)->assertUnauthorized();
        $otherTenant = Tenant::factory()->create(['is_active' => 1]);
        $this->actingAs($this->createFinanceAdmin($otherTenant), 'tenant-api')->withHeader('X-Tenant-ID', (string) $otherTenant->id);
        $this->postJson($url, $body)->assertNotFound();
        $this->actingAs($this->createFinanceAdmin($this->tenant, 'custom'), 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);
        $this->postJson($url, $body)->assertForbidden();
        $this->actingAs($this->createFinanceAdmin($this->tenant), 'tenant-api')->withHeader('X-Tenant-ID', (string) $this->tenant->id);

        $replacementId = $this->postJson($url, $body)->assertOk()
            ->assertJsonPath('data.replaces_payout_id', $this->payout->id)->json('data.id');
        $this->postJson($url, $body)->assertOk()->assertJsonPath('data.id', $replacementId);
        $this->postJson($url, array_replace($body, ['idempotency_key' => 'another-recovery']))->assertConflict();
        $this->postJson($url, array_replace($body, ['reason' => 'Different reason']))->assertConflict();
        $this->getJson('/api/tenant/v1/payouts/'.$this->payout->id)->assertOk()
            ->assertJsonPath('data.replacement_payout_id', $replacementId);

        $this->assertDatabaseCount('payouts', 2);
        $this->assertDatabaseHas('payout_events', ['payout_id' => $replacementId, 'event_type' => 9]);
        $this->assertSame(PayoutStatus::CANCELLED, $this->payout->refresh()->status);
        $replacement = Payout::findOrFail($replacementId);
        $this->startProcessing($replacement, 'send-replacement');
        $this->reviewPaid($replacement, 'RECOVERED-TRANSFER');
        $this->service->recordPaid($this->paidData($replacement));
        $this->assertSame(SettlementStatus::PAID, $this->payout->settlement()->first()->status);
        $this->assertSame(PayoutStatus::CANCELLED, $this->payout->refresh()->status);
    }

    public function test_replacement_cannot_process_until_a_started_legacy_ancestor_has_reviewed_non_execution(): void
    {
        $this->service->cancel($this->tenant->id, $this->payout->id, 'cancel-legacy', 'Cancelled', 1, 'TenantAdmin');
        $replacement = $this->service->recover(new PayoutRecoveryData(
            tenantId: $this->tenant->id,
            payoutId: $this->payout->id,
            vendorPayoutAccountId: (int) $this->payout->vendor_payout_account_id,
            reason: 'A replacement already existed at migration time.',
            idempotencyKey: 'recover-legacy',
            actorId: 1,
            actorType: 'TenantAdmin',
        ));
        // Reproduce the historical state where Finance created a replacement
        // without first establishing the preceding transfer's final outcome.
        DB::table('payouts')->where('id', $this->payout->id)->update(['transfer_cycle' => 1]);

        try {
            $this->startProcessing($replacement, 'try-legacy-replacement');
            self::fail('The earlier transfer must be resolved before sending a replacement.');
        } catch (PayoutRecoveryConflictException) {
            $this->assertSame(PayoutStatus::PENDING, $replacement->refresh()->status);
        }

        $this->reviewNonExecution($this->payout);
        $this->assertSame(PayoutStatus::PROCESSING, $this->startProcessing($replacement, 'send-legacy-after-review')->status);
    }

    public function test_database_allows_only_one_live_payout_for_a_settlement(): void
    {
        $this->expectException(QueryException::class);
        Payout::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'settlement_id' => $this->payout->settlement_id,
            'attempt_number' => 2,
            'currency_id' => $this->currency->id,
            'status' => PayoutStatus::PENDING,
        ]);
    }

    private function createFinanceAdmin(Tenant $tenant, string $permissionType = 'all'): TenantAdmin
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => $permissionType]);

        return TenantAdmin::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id, 'is_active' => 1]);
    }

    // --- Helpers -------------------------------------------------------

    private function seedRelationship(): array
    {
        $tenant = Tenant::factory()->create();
        $vendor = Vendor::factory()->create();
        $currency = Currency::factory()->create();

        \DB::table('tenant_vendors')->insert([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'status' => 2,
            'commission_percentage' => 10,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Approval also requires an enabled settlement setting for the pair:
        // without it `assertApprovalEligible()` refuses, and the fixture had
        // only the `tenant_vendors` row.
        \DB::table('tenant_vendor_settlement_settings')->insert([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'currency_id' => $currency->id,
            'cadence' => 1,
            'timezone' => 'UTC',
            'payout_delay_days' => 0,
            'minimum_payout_amount' => '0.00',
            'is_enabled' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$tenant, $vendor, $currency];
    }

    /**
     * @param  int  $monthsAgo  Which month to settle. Generation is idempotent
     *                          per (tenant, vendor, currency, period), so a
     *                          second payout needs a second period — with the
     *                          same one it returns the first payout, which is
     *                          the behaviour the idempotency case relies on.
     */
    private function createApprovedPayout(int $monthsAgo = 0): Payout
    {
        $month = now()->subMonthsNoOverflow($monthsAgo + 1);

        $commission = new OrderItemCommission;
        $commission->tenant_id = $this->tenant->id;
        $commission->vendor_id = $this->vendor->id;
        $commission->currency_id = $this->currency->id;
        $commission->order_id = rand(1, 1000000);
        $commission->order_item_id = rand(1, 1000000);
        $commission->gross_amount = '600.00';
        $commission->commission_base_amount = '600.00';
        $commission->commission_amount = '300.00';
        // `commission_type` casts to `CommissionRuleType`, a **string**
        // enum ('percentage' / 'fixed'); the literal 1 this fixture used
        // threw `"1" is not a valid backing value` before any assertion ran.
        $commission->commission_type = CommissionRuleType::PERCENTAGE->value;
        $commission->commission_value = '50.00';
        $commission->resolution_source = 'config_default';
        $commission->status = CommissionStatus::AVAILABLE->value;
        $commission->save();

        // Sources are bounded by `created_at` between the period's start and
        // end (OrderItemCommissionRepository::forSettlement), so a commission
        // left at `now()` gives an earlier period nothing to settle and
        // generation produces no settlement at all.
        $commission->forceFill(['created_at' => $month->copy()->startOfMonth()->addDay()])->save();

        $generation = $this->app->make(SettlementGenerationServiceInterface::class);
        $result = $generation->generate(new SettlementGenerationData(
            tenantId: $this->tenant->id,
            vendorId: $this->vendor->id,
            currencyId: $this->currency->id,
            period: new SettlementPeriod(
                start: $month->copy()->startOfMonth()->setTimezone('UTC')->toIso8601String(),
                end: $month->copy()->startOfMonth()->addMonth()->setTimezone('UTC')->toIso8601String(),
                timezone: 'UTC',
            ),
        ));

        // `external_account_reference` is an `encrypted` cast (SEC-001), so a
        // row inserted through the query builder stores plaintext and every
        // read of it throws `DecryptException`. Written through the model so
        // the cast applies.
        // One account per (vendor, tenant) — the pair is unique, and this
        // helper runs twice in the duplicate-reference test.
        $account = VendorPayoutAccount::firstOrCreate(
            ['vendor_id' => $this->vendor->id, 'tenant_id' => $this->tenant->id],
            [
                'provider' => 'bank',
                'external_account_reference' => self::DESTINATION,
            ],
        )->refresh();
        $accounts = $this->app->make(VendorPayoutAccountServiceInterface::class);
        $accounts->verify((int) $account->id, $account->destination_revision, 'fixture-owner-review', 1);

        $service = $this->app->make(SettlementPayoutServiceInterface::class);

        return $service->approve(new SettlementApprovalData(
            tenantId: $this->tenant->id,
            settlementId: $result->settlement->id,
            vendorPayoutAccountId: (int) $account->id,
            actorId: 1,
            actorType: 'TenantAdmin',
            note: null,
            idempotencyKey: 'approve:'.$result->settlement->id.':'.uniqid(),
        ));
    }

    private function startProcessing(Payout $payout, string $key): Payout
    {
        return $this->service->markProcessing($this->tenant->id, $payout->id, $key, 1, 'TenantAdmin', self::BANK_SOURCE);
    }

    private function reviewPaid(
        Payout $payout,
        string $reference,
        ?string $transferredAt = null,
        int $reviewerId = 2,
        string $bankSource = self::BANK_SOURCE,
        string $destination = self::DESTINATION,
    ): Payout {
        return $this->service->verifyEvidence(new PayoutEvidenceData(
            tenantId: $this->tenant->id,
            payoutId: $payout->id,
            outcome: PayoutEvidenceOutcome::PAID,
            evidenceReference: 'bank-proof-'.$payout->id.'-'.$reference,
            bankAccountReference: $bankSource,
            bankTransactionId: $reference,
            amount: (string) $payout->amount,
            currencyId: (int) $payout->currency_id,
            destinationReference: $destination,
            transferredAt: $transferredAt ?? now()->toIso8601String(),
            actorId: $reviewerId,
            actorType: 'TenantAdmin',
            idempotencyKey: 'review-'.$payout->id.'-'.$reference,
        ));
    }

    private function reviewNonExecution(Payout $payout): Payout
    {
        return $this->service->verifyEvidence(new PayoutEvidenceData(
            tenantId: $this->tenant->id,
            payoutId: $payout->id,
            outcome: PayoutEvidenceOutcome::NOT_EXECUTED,
            evidenceReference: 'bank-rejected-'.$payout->id,
            bankAccountReference: self::BANK_SOURCE,
            bankTransactionId: null,
            amount: null,
            currencyId: null,
            destinationReference: null,
            transferredAt: null,
            actorId: 2,
            actorType: 'TenantAdmin',
            idempotencyKey: 'review-negative-'.$payout->id,
        ));
    }

    private function paidData(Payout $payout, int $recorderId = 1): ManualPayoutData
    {
        return new ManualPayoutData(
            tenantId: $this->tenant->id,
            payoutId: $payout->id,
            note: null,
            actorId: $recorderId,
            actorType: 'TenantAdmin',
            idempotencyKey: 'paid-'.$payout->id,
        );
    }
}
