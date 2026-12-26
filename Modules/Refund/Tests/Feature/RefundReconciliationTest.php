<?php

declare(strict_types=1);

namespace Modules\Refund\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Models\CreditNote;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Enums\ReturnRefundMethod;
use Modules\OrderReturn\App\Enums\ReturnRefundProgress;
use Modules\OrderReturn\App\Enums\ReturnStatus;
use Modules\OrderReturn\App\Models\ReturnRequest;
use Modules\Payment\App\DTOs\RefundResult;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Reconciliation\CaseLedger;
use Modules\Payment\App\Reconciliation\ProviderObservation;
use Modules\Payment\App\Reconciliation\ProviderReconciliationEvidenceInterface;
use Modules\Payment\App\Reconciliation\ReconciliationCase;
use Modules\Payment\App\Services\PaymentService;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Jobs\ReconcileRefundWork;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Services\RefundReconciliationCheck;
use Modules\Refund\App\Services\RefundService;
use Modules\Refund\Tests\Feature\Concerns\BuildsRefundFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class RefundReconciliationTest extends TestCase
{
    use BuildsRefundFixtures;
    use RefreshDatabase;

    private RefundService $refunds;

    private CaseLedger $cases;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->setUpRefundFixtures();
        Currency::factory()->create(['id' => 1, 'code' => 'EGP']);
        PaymentGateway::factory()->paymob(['hmac_secret' => 'refund-fixture-secret'])->create(['tenant_id' => $this->tenantId]);
        $this->refunds = app(RefundService::class);
        $this->cases = app(CaseLedger::class);
    }

    public function test_pending_paymob_acknowledgement_retains_the_child_reference_until_confirmed(): void
    {
        $this->app->instance('payment-gateway.paymob', new PaymobGateway);
        Http::fake([
            '*/api/auth/tokens' => Http::response(['token' => 'fixture']),
            '*/api/acceptance/refunds' => Http::response(['success' => true, 'pending' => true, 'id' => 51]),
            '*/api/acceptance/transactions/51' => Http::response([
                'id' => 51, 'is_refund' => true, 'amount_cents' => 8000, 'success' => true, 'pending' => false,
            ]),
        ]);
        $order = $this->createOrder('80.00');
        $items = $this->createOrderItems($order, [['line_total' => '80.00']]);
        $payment = $this->createPaidPayment($order, '80.00', PaymentGatewayProvider::PAYMOB);
        $refund = $this->refunds->initiate($order, $this->linePayload($items), '80.00')[0]->refresh();
        self::assertSame(RefundStatus::PENDING, $refund->status);
        self::assertSame('51', $refund->provider_refund_id);
        self::assertNull($refund->verified_non_execution_at);
        self::assertSame('0.00', $this->refunds->availableHeadroom($payment));

        $refund->update(['dispatch_started_at' => now()->subMinutes(11)]);
        app()->call([new ReconcileRefundWork($this->tenantId), 'handle']);
        self::assertSame(RefundStatus::SUCCEEDED, $refund->refresh()->status);
        self::assertSame('51', $refund->provider_refund_id);
        Http::assertSentCount(4);
    }

    public function test_rejected_dispatch_claim_blocks_the_gateway_call_and_replay_uses_the_same_leg(): void
    {
        $order = $this->createOrder('80.00');
        $lines = $this->linePayload($this->createOrderItems($order, [['line_total' => '80.00']]));
        $this->createPaidPayment($order, '80.00', PaymentGatewayProvider::PAYMOB);
        $veto = true;
        Refund::updating(static function (Refund $refund) use (&$veto): bool {
            return ! $veto || ! $refund->isDirty('dispatch_started_at');
        });
        $this->mockPaymobGateway()->expects($this->never())->method('refund');
        [$pending] = $this->refunds->initiate($order, $lines, '80.00', idempotencyKey: 'dispatch-veto');
        self::assertNull($pending->fresh()->dispatch_started_at);
        self::assertNull($pending->fresh()->provider_refund_id);

        $veto = false;
        $this->mockPaymobGateway()->expects($this->once())->method('refund')
            ->willReturn(new RefundResult(true, 'confirmed-attempt', 'pending'));
        [$retry] = $this->refunds->initiate($order, $lines, '80.00', idempotencyKey: 'dispatch-veto');
        self::assertTrue($pending->is($retry));
        self::assertSame('confirmed-attempt', $retry->fresh()->provider_refund_id);
        self::assertNotNull($retry->fresh()->dispatch_started_at);
    }

    public function test_timeout_replay_keeps_headroom_and_never_dispatches_again(): void
    {
        $this->mockPaymobGateway()->expects($this->once())->method('refund')->willThrowException(new \RuntimeException('Timeout'));
        $order = $this->createOrder('80.00');
        $items = $this->createOrderItems($order, [['line_total' => '80.00']]);
        $payment = $this->createPaidPayment($order, '80.00', PaymentGatewayProvider::PAYMOB);
        $refund = $this->refunds->initiate($order, $this->linePayload($items), '80.00', idempotencyKey: 'timeout-demo')[0];

        $replay = $this->refunds->initiate($order, $this->linePayload($items), '80.00', idempotencyKey: 'timeout-demo')[0];
        $this->assertSame($refund->id, $replay->id);
        $this->assertSame(RefundStatus::PENDING, $replay->status);
        $this->assertNotNull($replay->dispatch_started_at);
        $this->assertSame('0.00', $this->refunds->availableHeadroom($payment));
        $this->assertSame('provider_dispatch_uncertain', $this->caseFor($refund)->reason);
        $this->assertSame(1, $this->cases->query('refund')->where('tenant_id', $this->tenantId)->count());
    }

    public function test_aged_dispatch_recovery_discovers_crash_without_redispatching(): void
    {
        config(['refund.dispatch_inquiry_max_attempts' => 2]);
        $driver = $this->mockPaymobGateway();
        $driver->expects($this->once())->method('refund')
            ->willReturn(new RefundResult(true, 'provider-refund-77', 'refunded'));
        $order = $this->createOrder('80.00');
        $items = $this->createOrderItems($order, [['line_total' => '80.00']]);
        $payment = $this->createPaidPayment($order, '80.00', PaymentGatewayProvider::PAYMOB);
        $driver->expects($this->exactly(2))->method('lookupRefund')
            ->with($this->callback(fn (PaymentGateway $gateway): bool => $gateway->tenant_id === $this->tenantId),
                $payment->provider_transaction_id, 'provider-refund-77', 8000)
            ->willReturn(null);
        $refund = $this->refunds->initiate($order, $this->linePayload($items), '80.00')[0];
        $refund->update(['dispatch_started_at' => now()->subMinutes(11)]);

        app()->call([new ReconcileRefundWork($this->tenantId), 'handle']);
        $this->assertSame(1, $this->refunds->unknownInquiryAttempts($refund));
        $this->assertFalse($this->cases->query('refund')->where('tenant_id', $this->tenantId)->exists());

        app()->call([new ReconcileRefundWork($this->tenantId), 'handle']);
        $this->assertSame(2, $this->refunds->unknownInquiryAttempts($refund));
        $this->assertSame('provider_refund_overdue', $this->caseFor($refund)->reason);

        app()->call([new ReconcileRefundWork($this->tenantId), 'handle']);
        $this->assertSame(RefundStatus::PENDING, $refund->fresh()->status);
        $this->assertSame('0.00', $this->refunds->availableHeadroom($payment));
        $this->assertSame(1, $this->cases->query('refund')->where('tenant_id', $this->tenantId)->count());
    }

    public function test_provider_observation_must_match_original_binding_and_exact_leg_before_settling_once(): void
    {
        $this->mockPaymobGateway()->expects($this->once())->method('refund')->willThrowException(new \RuntimeException('Timeout'));
        $order = $this->createOrder('80.00');
        $items = $this->createOrderItems($order, [['line_total' => '80.00']]);
        $payment = $this->createPaidInvoicePayment([$order], '80.00', PaymentGatewayProvider::PAYMOB);
        $refund = $this->refunds->initiate($order, $this->linePayload($items), '80.00')[0];
        $case = $this->caseFor($refund);
        $this->assertSame('provider_evidence_unavailable', app(RefundReconciliationCheck::class)->check($case, null, null)->reason);

        $this->bindObservation($this->observation($refund, $payment, 'refunded', evidenceId: ' '));
        $this->assertSame('provider_evidence_unavailable', app(RefundReconciliationCheck::class)->check($case, null, null)->reason);
        $this->assertSame(RefundStatus::PENDING, $refund->fresh()->status);

        $this->bindObservation($this->observation($refund, $payment, 'refunded', fingerprint: str_repeat('0', 64)));
        $this->assertSame('refund_leg_unverified', app(RefundReconciliationCheck::class)->check($case, null, null)->reason);

        $this->bindObservation($this->observation($refund, $payment, 'refunded', attemptKey: 'refund-999'));
        $this->assertSame('refund_leg_unverified', app(RefundReconciliationCheck::class)->check($case, null, null)->reason);
        $this->assertSame(RefundStatus::PENDING, $refund->fresh()->status);

        $this->bindObservation($this->observation($refund, $payment, 'refunded'));
        $checker = app(RefundReconciliationCheck::class);
        $this->assertSame('resolved', $checker->check($case, null, null)->state);
        $this->assertSame('resolved', $checker->check($case, null, null)->state);
        $this->assertSame(RefundStatus::SUCCEEDED, $refund->fresh()->status);
        $this->assertSame('provider-refund-verified', $refund->fresh()->provider_refund_id);
        $this->assertSame(1, CreditNote::query()->where('tenant_id', $this->tenantId)->where('refund_id', $refund->id)->count());
    }

    public function test_provider_success_above_the_payment_ceiling_cannot_resolve_the_case(): void
    {
        $this->mockPaymobGateway()->expects($this->once())->method('refund')->willThrowException(new \RuntimeException('Timeout'));
        $order = $this->createOrder('80.00');
        $items = $this->createOrderItems($order, [['line_total' => '80.00']]);
        $payment = $this->createPaidInvoicePayment([$order], '80.00', PaymentGatewayProvider::PAYMOB);
        [$refund] = $this->refunds->initiate($order, $this->linePayload($items), '80.00');
        $case = $this->caseFor($refund);
        Payment::query()->whereKey($payment)->update(['amount' => '75.00']);
        $this->bindObservation($this->observation($refund, $payment, 'refunded'));

        $result = app(RefundReconciliationCheck::class)->check($case, null, null);
        self::assertSame(RefundStatus::PENDING, $refund->fresh()->status);
        self::assertSame('needs_review', $result->state);
        self::assertSame('refund_ceiling_exceeded', $result->reason);
        self::assertSame(0, CreditNote::query()->where('refund_id', $refund->id)->count());
    }

    public static function providerRefundIdentities(): array
    {
        return [
            'persisted provider reference' => [true, false],
            'persisted attempt identity' => [false, false],
            'late success after failure without a refund id on the case' => [true, true],
        ];
    }

    #[DataProvider('providerRefundIdentities')]
    public function test_review_reference_can_resolve_only_the_exact_refund_on_the_case_payment(bool $acknowledged, bool $late): void
    {
        $dispatch = $this->mockPaymobGateway()->expects($this->exactly(2))->method('refund');
        if ($acknowledged) {
            $dispatch->willReturnOnConsecutiveCalls(
                new RefundResult(true, 'refund-reference', 'refunded'),
                new RefundResult(true, 'other-reference', 'refunded'),
            );
        } else {
            $dispatch->willThrowException(new \RuntimeException('Timeout'));
        }
        $order = $this->createOrder('80.00');
        $items = $this->createOrderItems($order, [['line_total' => '80.00']]);
        $payment = $this->createPaidInvoicePayment([$order], '80.00', PaymentGatewayProvider::PAYMOB);
        $refund = $this->refunds->initiate($order, $this->linePayload($items), '80.00')[0];
        $otherOrder = $this->createOrder('80.00');
        $otherItems = $this->createOrderItems($otherOrder, [['line_total' => '80.00']]);
        $otherPayment = $this->createPaidInvoicePayment([$otherOrder], '80.00', PaymentGatewayProvider::PAYMOB);
        $otherRefund = $this->refunds->initiate($otherOrder, $this->linePayload($otherItems), '80.00')[0];
        $event = PaymentEvent::query()->create([
            'tenant_id' => $this->tenantId,
            'provider' => $payment->provider->value,
            'event_type' => 'refund',
            'provider_event_id' => 'ambiguous-review-event',
            'payload' => [],
            'processed' => 1,
            'processed_at' => now(),
            'idempotency_key' => 'event-review-fixture',
        ]);
        $case = $this->cases->open('refund', $this->tenantId, 'refund_event_review', 'event:'.$event->id, [
            'payment_id' => $payment->id,
            'payment_event_id' => $event->id,
            'invoice_id' => $payment->invoice_id,
            'provider' => $payment->provider->value,
            'currency_id' => $payment->currency_id,
        ], 'refund_leg_unverified');

        $checker = app(RefundReconciliationCheck::class);
        $this->assertSame('trusted_observation_required', $checker->check($case, null, null)->reason);
        $this->assertSame('trusted_observation_required', $checker->check($case, (int) $event->id, 'refund-reference')->reason);
        $this->assertSame('provider_evidence_unavailable', $checker->check($case, null, 'refund-reference')->reason);

        $this->bindObservation($this->observation($otherRefund, $otherPayment, 'refunded', reference: 'other-reference',
            includeAttemptKey: ! $acknowledged), 'other-reference');
        $this->assertSame('refund_leg_unverified', app(RefundReconciliationCheck::class)->check($case, null, 'other-reference')->reason);
        $this->assertSame(RefundStatus::PENDING, $refund->fresh()->status);
        $this->assertSame(RefundStatus::PENDING, $otherRefund->fresh()->status);

        if ($late) {
            $refund = $this->refunds->markFailed($refund, 'Provider rejection.');
            $this->assertSame(RefundStatus::FAILED, $refund->status);
            $this->assertNull($case->refund_id);
        }
        $this->bindObservation($this->observation($refund, $payment, 'refunded', reference: 'refund-reference',
            includeAttemptKey: ! $acknowledged), 'refund-reference');
        $this->assertSame('resolved', app(RefundReconciliationCheck::class)->check($case, null, 'refund-reference')->state);
        $this->assertSame(RefundStatus::SUCCEEDED, $refund->fresh()->status);
        $this->assertSame(RefundStatus::PENDING, $otherRefund->fresh()->status);
        $this->assertSame($event->getRawOriginal('processed_at'), $event->fresh()->getRawOriginal('processed_at'));
        $this->assertSame($event->payload, $event->fresh()->payload);
    }

    public static function acknowledgmentWorkers(): array
    {
        return ['immediate worker' => [false], 'scheduled recovery after lost queue dispatch' => [true]];
    }

    #[DataProvider('acknowledgmentWorkers')]
    public function test_signed_refund_before_dispatch_acknowledgment_is_reconciled_without_resetting_its_receipt(bool $defer): void
    {
        if ($defer) {
            Queue::fake([ReconcileRefundWork::class]);
        }
        $driver = Mockery::mock(PaymobGateway::class)->makePartial();
        $this->app->instance('payment-gateway.paymob', $driver);
        $order = $this->createOrder('80.00');
        $items = $this->createOrderItems($order, [['line_total' => '80.00']]);
        $payment = $this->createPaidInvoicePayment([$order], '80.00', PaymentGatewayProvider::PAYMOB);
        $intent = PaymentIntent::query()->create([
            'tenant_id' => $this->tenantId,
            'invoice_id' => $payment->invoice_id,
            'provider' => PaymentGatewayProvider::PAYMOB->value,
            'provider_intent_id' => '67001',
            'amount' => '80.00',
            'currency_id' => 1,
            'status' => PaymentIntentStatus::SUCCEEDED,
        ]);
        $payment->update(['payment_intent_id' => $intent->id]);
        $payload = ['obj' => [
            'id' => '87525',
            'order' => ['id' => 67001],
            'amount_cents' => 8000,
            'currency' => 'EGP',
            'success' => true,
            'is_refunded' => true,
            'has_parent_transaction' => true,
            'pending' => false,
        ]];
        $signed = (new \ReflectionMethod(PaymobGateway::class, 'concatenateHmacFields'))->invoke($driver, $payload['obj']);
        $hmac = hash_hmac('sha512', $signed, 'refund-fixture-secret');
        $request = Request::create('/provider?'.http_build_query(['hmac' => $hmac]), 'POST',
            server: ['CONTENT_TYPE' => 'application/json'], content: json_encode($payload, JSON_THROW_ON_ERROR));
        $retained = null;
        $driver->shouldReceive('refund')->once()->andReturnUsing(function () use ($request, &$retained): RefundResult {
            $this->assertTrue(app(PaymentService::class)->handleWebhook('paymob', $request));
            $retained = PaymentEvent::query()->where('tenant_id', $this->tenantId)->where('provider_event_id', '87525')->sole();
            $this->assertNotNull($retained->processed_at);
            $this->assertSame('refund_leg_unverified', $retained->payload['_cartjoin_reconciliation']);

            return new RefundResult(true, '87525', 'refunded');
        });

        $refund = $this->refunds->initiate($order, $this->linePayload($items), '80.00')[0];
        if ($defer) {
            $this->assertSame(RefundStatus::PENDING, $refund->fresh()->status);
            app()->call([new ReconcileRefundWork($this->tenantId), 'handle']);
        }
        $this->assertSame(RefundStatus::SUCCEEDED, $refund->fresh()->status);
        $this->assertSame($retained->getRawOriginal('processed_at'), $retained->fresh()->getRawOriginal('processed_at'));
        $this->assertSame($retained->payload, $retained->fresh()->payload);
        $this->assertSame('resolved', $this->cases->query('refund')->where('tenant_id', $this->tenantId)
            ->where('payment_event_id', $retained->id)->sole()->state);
    }

    #[TestWith([true], 'definitive synchronous decline')]
    #[TestWith([false], 'verified evidence after ambiguous acknowledgment')]
    public function test_confirmed_non_execution_enables_one_replacement_without_redistributing_a_settled_sibling(bool $declined): void
    {
        $this->mockPaymobGateway()->expects($this->exactly(2))->method('refund')
            ->willReturnOnConsecutiveCalls(new RefundResult(false, status: $declined ? 'failed' : null),
                new RefundResult(true, 'replacement-ref', 'refunded'));
        $order = $this->createOrder('100.00');
        $items = $this->createOrderItems($order, [['line_total' => '100.00']]);
        $this->createPaidPayment($order, '40.00');
        $payment = $this->createPaidInvoicePayment([$order], '60.00', PaymentGatewayProvider::PAYMOB);
        $return = ReturnRequest::query()->create([
            'tenant_id' => $this->tenantId,
            'order_id' => $order->id,
            'user_id' => $order->user_id,
            'return_number' => 'RET-RECON-001',
            'status' => ReturnStatus::RECEIVED,
            'refund_method' => ReturnRefundMethod::ORIGINAL_PAYMENT,
            'refund_progress' => ReturnRefundProgress::PENDING,
            'received_at' => now(),
        ]);
        [$sibling, $original] = $this->refunds->initiate($order, $this->linePayload($items), '100.00',
            idempotencyKey: 'mixed-demo', sourceType: 'return', sourceId: (int) $return->id);
        $this->refunds->settle($sibling, $this->makeTenantAdmin());

        if (! $declined) {
            $this->assertSame(RefundStatus::PENDING, $original->fresh()->status);
            $this->assertNull($original->fresh()->verified_non_execution_at);
            $this->assertFalse($this->refunds->canReplaceFailedLeg($original));
            $this->assertSame('0.00', $this->refunds->availableHeadroom($payment));
            $this->bindObservation($this->observation($original, $payment, 'refund_rejected_final', reference: null));
            $verified = app(RefundReconciliationCheck::class)->check($this->caseFor($original), null, null);
            $this->assertSame('refund_rejected_final', $verified->reason);
        }
        $this->assertSame(RefundStatus::FAILED, $original->fresh()->status);
        $this->assertNotNull($original->fresh()->verified_non_execution_at);
        $checker = app(RefundReconciliationCheck::class);
        $case = $this->caseFor($original, 'refund_source_attention');
        $this->assertSame('refund_rejected_final', $case->reason);
        $returns = app(ReturnServiceInterface::class);
        $waiting = $returns->reconcileRefund($this->tenantId, (int) $return->id);
        $this->assertSame(ReturnRefundProgress::ATTENTION, $waiting->refund_progress);

        $this->assertSame('refund_replacement_queued', $checker->replace($case)->reason);
        $this->assertSame('refund_replacement_queued', $checker->replace($case)->reason);
        $replacement = Refund::query()->where('tenant_id', $this->tenantId)->where('retry_of_refund_id', $original->id)->sole();
        $this->assertSame($original->refund_command_id, $replacement->refund_command_id);
        $this->assertSame($original->amount, $replacement->amount);
        $this->assertSame($original->items()->first()->amount, $replacement->items()->first()->amount);
        $this->assertSame(RefundStatus::SUCCEEDED, $sibling->fresh()->status);
        $this->assertSame(RefundStatus::FAILED, $original->fresh()->status);

        app()->call([new ReconcileRefundWork($this->tenantId), 'handle']);
        $this->refunds->markSucceeded($replacement->fresh(), 'replacement-ref');
        $settled = $returns->reconcileRefund($this->tenantId, (int) $return->id);
        $this->assertSame(ReturnStatus::REFUNDED, $settled->status);
        $this->assertSame(ReturnRefundProgress::SETTLED, $settled->refund_progress);
        $this->assertSame('100.00', $order->fresh()->refunded_total);
        $this->assertSame(2, CreditNote::query()->where('tenant_id', $this->tenantId)
            ->whereIn('refund_id', [$sibling->id, $replacement->id])->count());
        $this->assertSame(2, Refund::query()->where('tenant_id', $this->tenantId)->effectiveLegs()->count());
    }

    private function caseFor(Refund $refund, string $kind = 'refund_dispatch_unknown'): ReconciliationCase
    {
        return $this->cases->query('refund')->where('tenant_id', $this->tenantId)->where('refund_id', $refund->id)
            ->get()->sole(fn (ReconciliationCase $case): bool => $case->kind === $kind);
    }

    private function bindObservation(ProviderObservation $observation, ?string $submittedReference = null): void
    {
        $adapter = $this->createMock(ProviderReconciliationEvidenceInterface::class);
        if ($submittedReference === null) {
            $adapter->method('lookup')->willReturn($observation);
        } else {
            $adapter->expects($this->once())->method('lookup')->with($this->isInstanceOf(ReconciliationCase::class), $submittedReference)
                ->willReturn($observation);
        }
        $this->app->instance(ProviderReconciliationEvidenceInterface::class, $adapter);
    }

    private function observation(Refund $refund, Payment $payment, string $status,
        ?string $fingerprint = null, ?string $attemptKey = null, ?string $reference = 'provider-refund-verified',
        bool $includeAttemptKey = true, ?string $evidenceId = null): ProviderObservation
    {
        return new ProviderObservation(
            evidenceId: $evidenceId ?? 'proof-'.$refund->id,
            tenantId: $this->tenantId,
            provider: $payment->provider->value,
            bindingFingerprint: $fingerprint ?? $refund->dispatch_binding_fingerprint,
            isTest: false,
            status: $status,
            amount: $refund->amount,
            currency: 'EGP',
            providerTransactionId: $payment->provider_transaction_id,
            providerRefundId: $reference,
            refundAttemptKey: $includeAttemptKey ? ($attemptKey ?? 'refund-'.$refund->id) : null,
        );
    }
}
