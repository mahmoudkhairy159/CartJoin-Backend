<?php

declare(strict_types=1);

namespace Modules\Payment\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Payment\App\Enums\PaymentGatewayProvider;
use Modules\Payment\App\Enums\PaymentIntentStatus;
use Modules\Payment\App\Enums\PaymentIntentStatusCode;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Reconciliation\CaseLedger;
use Modules\Payment\App\Reconciliation\ReconciliationKind;
use Modules\Payment\App\Reconciliation\ReconciliationState;
use Modules\Payment\App\Services\PaymentDeclineRecovery;
use Modules\Payment\App\Services\PaymentReconciliationCheck;

final class ReconcilePaymentWork implements ServicesExistingTenantObligations, ShouldQueue
{
    use Dispatchable, Queueable, TenantAwareJob;

    private const BATCH = 50;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(PaymentReconciliationCheck $check, PaymentDeclineRecovery $declines, CaseLedger $ledger): void
    {
        $this->discoverHostedIntents($check);
        $this->inquireUnpublishedAttempts($check, $ledger);
        $this->discoverRetainedEvents($ledger);
        $this->discoverLegacyDeclines($declines);
        $declines->sweep($this->tenantId);
    }

    private function discoverHostedIntents(PaymentReconciliationCheck $check): void
    {
        // Published attempts belong to the dedicated ExpireStalePaymentsJob.
        // Exclude them and previous cases before limiting the batch, or a
        // backlog in review can hide a new interrupted submission indefinitely.
        PaymentIntent::query()->where('tenant_id', $this->tenantId)->where('provider', PaymentGatewayProvider::PAYMOB->value)
            ->whereIn('status', [
                PaymentIntentStatusCode::PENDING->value,
                PaymentIntentStatusCode::REQUIRES_ACTION->value,
                PaymentIntentStatusCode::PROCESSING->value,
            ])
            ->where('created_at', '<=', now()->subMinutes(10))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('payments')
                ->whereColumn('payments.tenant_id', 'payment_intents.tenant_id')
                ->whereColumn('payments.payment_intent_id', 'payment_intents.id'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('payment_reconciliation_cases')
                ->whereColumn('payment_reconciliation_cases.tenant_id', 'payment_intents.tenant_id')
                ->whereColumn('payment_reconciliation_cases.payment_intent_id', 'payment_intents.id')
                ->where('payment_reconciliation_cases.kind', ReconciliationKind::HOSTED_ATTEMPT_UNKNOWN->value))
            ->orderBy('created_at')->orderBy('id')->limit(self::BATCH)->get()
            ->each(function (PaymentIntent $intent) use ($check): void {
                $this->discoverSafely((int) $intent->id, function () use ($intent, $check): void {
                    $current = PaymentIntent::query()->where('tenant_id', $this->tenantId)->lockForUpdate()->find($intent->id);
                    if ($current === null || ! in_array($current->status, [PaymentIntentStatus::PENDING, PaymentIntentStatus::REQUIRES_ACTION, PaymentIntentStatus::PROCESSING], true)) {
                        return;
                    }
                    if (Payment::query()->where('tenant_id', $this->tenantId)->where('payment_intent_id', $current->id)->exists()) {
                        return;
                    }
                    // No payment row: a PENDING/PROCESSING intent never got its
                    // provider call, or a REQUIRES_ACTION intent published but
                    // the payment row never landed. Either way the provider may
                    // still capture. Recovery can inquire but never recreate.
                    $check->recordUnpublishedIntent($current, 'hosted_publication_incomplete');
                });
            });
    }

    /** One automatic read for an abandoned submission, outside all database locks. */
    private function inquireUnpublishedAttempts(PaymentReconciliationCheck $check, CaseLedger $ledger): void
    {
        $cases = $ledger->query('payment')->where('tenant_id', $this->tenantId)
            ->where('kind', ReconciliationKind::HOSTED_ATTEMPT_UNKNOWN->value)
            ->where('state', ReconciliationState::NEEDS_REVIEW->value)
            ->whereNull('payment_id')->whereNull('lease_token')->where('attempts', 0)
            ->where('opened_at', '<=', now()->subMinutes(10))
            ->whereNotNull('invoice_id')->orderBy('id')->limit(5)->get();

        foreach ($cases as $case) {
            try {
                $result = $check->check($case, null, null);
                $ledger->finish($case, $result, $case->revision);
            } catch (\Throwable $error) {
                Log::warning('Payment inquiry deferred.', [
                    'tenant_id' => $this->tenantId, 'case_id' => $case->id, 'error_type' => $error::class,
                ]);
            }
        }
    }

    private function discoverRetainedEvents(CaseLedger $ledger): void
    {
        $hasRefundCases = Schema::hasTable('refund_reconciliation_cases');
        PaymentEvent::query()->where('tenant_id', $this->tenantId)->where('created_at', '<=', now()->subMinutes(10))
            ->where(fn ($query) => $query
                ->where(fn ($pending) => $pending->where('processed', false)
                    ->whereNotNull('payload->_cartjoin_verified_observation->payment_id'))
                ->orWhereIn('payload->_cartjoin_reconciliation', [
                    'capture_terms_unverified', 'duplicate_invoice_capture', 'duplicate_payment_capture', 'refund_leg_unverified',
                ]))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('payment_reconciliation_cases')
                ->whereColumn('payment_reconciliation_cases.tenant_id', 'payment_events.tenant_id')
                ->whereColumn('payment_reconciliation_cases.payment_event_id', 'payment_events.id'))
            ->when($hasRefundCases, fn ($events) => $events->whereNotExists(fn ($query) => $query->selectRaw('1')->from('refund_reconciliation_cases')
                ->whereColumn('refund_reconciliation_cases.tenant_id', 'payment_events.tenant_id')
                ->whereColumn('refund_reconciliation_cases.payment_event_id', 'payment_events.id')))
            ->orderBy('created_at')->orderBy('id')->limit(self::BATCH)->get()
            ->each(function (PaymentEvent $event) use ($hasRefundCases, $ledger): void {
                $this->discoverSafely((int) $event->id, function () use ($event, $hasRefundCases, $ledger): void {
                    $current = PaymentEvent::query()->where('tenant_id', $this->tenantId)->lockForUpdate()->find($event->id);
                    $payload = $current?->payload ?? [];
                    $review = $payload['_cartjoin_reconciliation'] ?? null;
                    if ($current === null || ($current->processed && $review === null)) {
                        return;
                    }
                    $paymentId = $payload['_cartjoin_verified_observation']['payment_id'] ?? $payload['_cartjoin_payment_id'] ?? null;
                    $payment = (is_int($paymentId) || (is_string($paymentId) && ctype_digit($paymentId)))
                        ? Payment::query()->where('tenant_id', $this->tenantId)->where('provider', $current->provider)->find($paymentId) : null;
                    $refund = $review === 'refund_leg_unverified' || str_starts_with($current->event_type, 'refund.')
                        || $current->event_type === 'payment.refunded';
                    $area = $refund && $hasRefundCases ? 'refund' : 'payment';
                    // Existing rows without a signed attestation are review only.
                    $ledger->open($area, $this->tenantId, $area.'_event_review', 'event:'.$current->id, [
                        'payment_event_id' => $current->id,
                        'payment_id' => $payment?->id,
                        'payment_intent_id' => $payment?->payment_intent_id,
                        'invoice_id' => $payment?->invoice_id,
                        'order_id' => $payment?->order_id,
                        'provider' => $current->provider,
                        'amount' => $payment?->amount,
                        'currency_id' => $payment?->currency_id,
                    ], $review ?? 'verified_event_processing_delayed');
                });
            });
    }

    private function discoverLegacyDeclines(PaymentDeclineRecovery $declines): void
    {
        Payment::query()->where('tenant_id', $this->tenantId)->where('status', PaymentStatusCode::FAILED->value)
            ->where('metadata->checkout_closed_by_provider', true)
            ->where(fn ($query) => $query
                ->whereExists(fn ($invoice) => $invoice->selectRaw('1')->from('invoices')
                    ->whereColumn('invoices.tenant_id', 'payments.tenant_id')->whereColumn('invoices.id', 'payments.invoice_id')
                    ->whereIn('invoices.status', InvoiceStatus::cancellableValues()))
                ->orWhereExists(fn ($order) => $order->selectRaw('1')->from('orders')
                    ->whereColumn('orders.tenant_id', 'payments.tenant_id')->whereColumn('orders.id', 'payments.order_id')
                    ->where('orders.status', '!=', OrderStatusCode::CANCELLED->value)))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('payment_reconciliation_cases')
                ->whereColumn('payment_reconciliation_cases.tenant_id', 'payments.tenant_id')
                ->whereColumn('payment_reconciliation_cases.payment_id', 'payments.id')
                ->whereIn('payment_reconciliation_cases.kind', [
                    ReconciliationKind::DECLINE_CLEANUP->value, ReconciliationKind::DECLINE_INVOICE_FINALIZATION->value,
                ]))
            ->orderBy('id')->limit(self::BATCH)->get()
            ->each(fn (Payment $payment) => $this->discoverSafely((int) $payment->id, fn () => $declines->retainLegacyFailure($payment)));
    }

    private function discoverSafely(int $sourceId, callable $record): void
    {
        try {
            DB::transaction(function () use ($record): void {
                DB::table('tenants')->where('id', $this->tenantId)->lockForUpdate()->first();
                $record();
            }, 3);
        } catch (\Throwable $error) {
            Log::warning('Payment reconciliation discovery deferred.', [
                'tenant_id' => $this->tenantId, 'source_id' => $sourceId, 'error_type' => $error::class,
            ]);
        }
    }
}
