<?php

declare(strict_types=1);

namespace Modules\Refund\App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Reconciliation\CaseCheck;
use Modules\Payment\App\Reconciliation\CaseCheckResult;
use Modules\Payment\App\Reconciliation\CaseLedger;
use Modules\Payment\App\Reconciliation\ProviderObservation;
use Modules\Payment\App\Reconciliation\ProviderReconciliationEvidenceInterface;
use Modules\Payment\App\Reconciliation\ReconciliationCase;
use Modules\Payment\App\Reconciliation\ReconciliationKind;
use Modules\Payment\App\Reconciliation\ReconciliationState;
use Modules\Payment\App\Services\PaymentService;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundFundingRail;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Exceptions\InvalidRefundTransitionException;
use Modules\Refund\App\Models\Refund;

final readonly class RefundReconciliationCheck implements CaseCheck
{
    public function __construct(
        private CaseLedger $ledger,
        private RefundService $refunds,
        private PaymentService $payments,
        private ProviderReconciliationEvidenceInterface $evidence,
    ) {}

    public function check(ReconciliationCase $case, ?int $eventId, ?string $reference): CaseCheckResult
    {
        if ($case->area() !== 'refund') {
            return new CaseCheckResult('needs_review', 'refund_leg_unverified');
        }
        if ($eventId !== null) {
            return $this->payments->reconcileRetainedObservation($case, $eventId);
        }
        if ($reference === null && $case->payment_event_id !== null) {
            return $this->payments->reconcileRetainedObservation($case, (int) $case->payment_event_id);
        }
        if ($case->refund_id === null && (
            $case->kind !== 'refund_event_review' || $reference === null || $case->payment_id === null
            || ! Payment::query()->where('tenant_id', $case->tenant_id)->whereKey($case->payment_id)->exists()
        )) {
            return new CaseCheckResult('needs_review', 'refund_leg_unverified');
        }
        if ($case->kind === 'refund_source_attention' && $reference === null) {
            $refund = $this->scopedRefund($case)->firstOrFail();
            if ($refund->verified_non_execution_at !== null) {
                return new CaseCheckResult('needs_review', $this->refunds->canReplaceFailedLeg($refund)
                    ? 'refund_rejected_final'
                    : 'refund_replacement_unavailable');
            }
        }

        $observation = $this->evidence->lookup($case, $reference);
        if ($observation === null || trim($observation->evidenceId) === '') {
            return new CaseCheckResult('waiting_for_evidence', 'provider_evidence_unavailable');
        }

        return $this->ledger->applyEvidence($case, 'refund-provider:'.$observation->bindingFingerprint.':'.$observation->evidenceId,
            fn (): CaseCheckResult => $this->applyProviderObservation($case, $observation), $observation->receipt());
    }

    public function replace(ReconciliationCase $case): CaseCheckResult
    {
        if ($case->kind !== 'refund_source_attention' || $case->refund_id === null) {
            return new CaseCheckResult('needs_review', 'refund_replacement_unavailable');
        }

        return DB::transaction(function () use ($case): CaseCheckResult {
            $current = $this->ledger->locked($case);
            if ($current->state === 'resolved') {
                return new CaseCheckResult('resolved', $current->reason);
            }
            if ($current->revision !== $case->revision || $current->lease_token !== $case->lease_token
                || $current->reason !== 'refund_rejected_final') {
                return new CaseCheckResult('needs_review', 'refund_replacement_unavailable');
            }

            $refund = $this->scopedRefund($current)->firstOrFail();

            return $this->refunds->replaceFailedLeg($refund) === null
                ? new CaseCheckResult('needs_review', 'refund_replacement_unavailable')
                : new CaseCheckResult('resolved', 'refund_replacement_queued');
        }, 3);
    }

    public function reconcileAcknowledgedEvents(Refund $refund): void
    {
        $payment = $refund->payment;
        if ($payment === null || (int) $payment->tenant_id !== (int) $refund->tenant_id || $refund->provider_refund_id === null) {
            return;
        }
        $events = PaymentEvent::query()->where('tenant_id', $refund->tenant_id)->where('provider', $payment->provider->value)
            ->where('provider_event_id', $refund->provider_refund_id)->select('id');

        $this->replayableCases((int) $refund->tenant_id)->where('payment_id', $payment->id)
            ->whereIn('payment_event_id', $events)->orderBy('id')->limit(10)->get()
            ->each($this->reconcileEventCase(...));
    }

    public function reconcileRetainedEvents(int $tenantId): void
    {
        $this->replayableCases($tenantId)->whereExists(fn ($known) => $known->selectRaw('1')
            ->from('payment_events')
            ->join('refunds as acknowledged', function ($join): void {
                $join->on('acknowledged.tenant_id', 'payment_events.tenant_id')
                    ->on('acknowledged.provider_refund_id', 'payment_events.provider_event_id');
            })
            ->whereColumn('payment_events.id', 'refund_reconciliation_cases.payment_event_id')
            ->whereColumn('payment_events.tenant_id', 'refund_reconciliation_cases.tenant_id')
            ->whereColumn('acknowledged.payment_id', 'refund_reconciliation_cases.payment_id')
            ->where('acknowledged.status', RefundStatus::PENDING->value))
            ->orderBy('updated_at')->orderBy('id')->limit(50)->get()
            ->each($this->reconcileEventCase(...));
    }

    private function replayableCases(int $tenantId): Builder
    {
        return $this->ledger->query('refund')->where('tenant_id', $tenantId)
            ->where('kind', ReconciliationKind::REFUND_EVENT_REVIEW->value)->where('attempts', '<', 3)
            ->whereIn('state', [ReconciliationState::NEEDS_REVIEW->value, ReconciliationState::WAITING_FOR_EVIDENCE->value])
            ->whereNull('lease_token');
    }

    private function reconcileEventCase(ReconciliationCase $case): void
    {
        $result = $this->check($case, (int) $case->payment_event_id, null);
        $this->ledger->finish($case, $result, $case->revision);
    }

    private function applyProviderObservation(ReconciliationCase $case, ProviderObservation $observation): CaseCheckResult
    {
        $payment = Payment::query()->where('tenant_id', $case->tenant_id)->lockForUpdate()->find($case->payment_id);
        if ($payment === null) {
            return new CaseCheckResult('needs_review', 'refund_leg_unverified');
        }
        $refund = $case->refund_id === null
            ? $this->findObservedRefund($case, $payment, $observation)
            : $this->scopedRefund($case)->lockForUpdate()->first();
        if ($refund === null || ! $this->matchesEvidence($refund, $payment, $observation)) {
            return new CaseCheckResult('needs_review', 'refund_leg_unverified');
        }

        if ($observation->status === 'refunded') {
            if ($refund->status === RefundStatus::SUCCEEDED) {
                return new CaseCheckResult('resolved', 'provider_refund_confirmed');
            }

            // BE-4: a provider success for a FAILED leg with no replacement
            // leg is adopted automatically instead of sitting as a conflict
            // while the tenant could re-refund the same money. A replaced
            // leg (or any other status) keeps the conflict case.
            if ($refund->status === RefundStatus::FAILED
                && ! Refund::query()->where('tenant_id', $refund->tenant_id)->where('retry_of_refund_id', $refund->id)->exists()) {
                try {
                    $this->refunds->markSucceededFromFailed($refund, $observation->providerRefundId);
                } catch (InvalidRefundTransitionException) {
                    return new CaseCheckResult('needs_review', 'provider_refund_outcome_conflict');
                }

                // An integrity-ceiling refusal leaves the leg FAILED — the
                // committed case documents it; this check stays open.
                $adopted = $this->scopedRefund($case)->first();

                return $adopted?->status === RefundStatus::SUCCEEDED
                    ? new CaseCheckResult('resolved', 'provider_refund_confirmed')
                    : new CaseCheckResult('needs_review', 'refund_ceiling_exceeded');
            }

            if ($refund->status !== RefundStatus::PENDING || $refund->verified_non_execution_at !== null) {
                return new CaseCheckResult('needs_review', 'provider_refund_outcome_conflict');
            }
            $this->refunds->markSucceeded($refund, $observation->providerRefundId);

            return new CaseCheckResult('resolved', 'provider_refund_confirmed');
        }
        if ($observation->status !== 'refund_rejected_final'
            || ! in_array($refund->status, [RefundStatus::PENDING, RefundStatus::FAILED], true)) {
            return new CaseCheckResult('needs_review', 'provider_refund_outcome_conflict');
        }

        return new CaseCheckResult('needs_review', $this->refunds->recordVerifiedNonExecution($refund, $observation->providerRefundId)
            ? 'refund_rejected_final'
            : 'refund_replacement_unavailable');
    }

    private function scopedRefund(ReconciliationCase $case): Builder
    {
        return Refund::query()->where('tenant_id', $case->tenant_id)->where('order_id', $case->order_id)
            ->where('payment_id', $case->payment_id)->whereKey($case->refund_id);
    }

    private function findObservedRefund(ReconciliationCase $case, Payment $payment, ProviderObservation $observation): ?Refund
    {
        $attemptRefundId = null;
        if (preg_match('/^refund-([1-9][0-9]*)$/D', $observation->refundAttemptKey ?? '', $matches)
            && (string) (int) $matches[1] === $matches[1]) {
            $attemptRefundId = (int) $matches[1];
        }
        $reference = $observation->providerRefundId;
        if ($reference === null && $attemptRefundId === null) {
            return null;
        }

        $refunds = Refund::query()->where('tenant_id', $case->tenant_id)->where('payment_id', $payment->id)
            ->where(function (Builder $identity) use ($reference, $attemptRefundId): void {
                if ($reference !== null) {
                    $identity->where('provider_refund_id', $reference);
                }
                if ($attemptRefundId !== null) {
                    $identity->orWhere('id', $attemptRefundId);
                }
            })->lockForUpdate()->limit(2)->get();

        $refund = $refunds->count() === 1 ? $refunds->first() : null;

        return $refund !== null && ($case->order_id === null || (int) $refund->order_id === (int) $case->order_id)
            ? $refund
            : null;
    }

    private function matchesEvidence(Refund $refund, Payment $payment, ProviderObservation $observation): bool
    {
        if ($refund->dispatch_started_at === null || $refund->dispatch_binding_fingerprint === null
            || ($refund->funding_rail !== null && $refund->funding_rail !== RefundFundingRail::EXTERNAL)
            || $refund->destination !== RefundDestination::ORIGINAL_PAYMENT
            || $observation->tenantId !== (int) $refund->tenant_id
            || $observation->provider !== $payment->provider->value
            || ! hash_equals($refund->dispatch_binding_fingerprint, $observation->bindingFingerprint)
            || $observation->isTest !== (($payment->metadata['is_test'] ?? false) === true)
            || $payment->provider_transaction_id === null || $payment->provider_transaction_id === ''
            || $observation->providerTransactionId !== (string) $payment->provider_transaction_id
            || (int) $payment->currency_id !== (int) $refund->currency_id
            || $observation->currency !== $refund->currency?->code
            || ! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $observation->amount)
            || bccomp($observation->amount, (string) $refund->amount, 2) !== 0) {
            return false;
        }

        $attemptKey = 'refund-'.$refund->id;
        if ($observation->refundAttemptKey !== null && $observation->refundAttemptKey !== $attemptKey) {
            return false;
        }
        $reference = $observation->providerRefundId;
        if ($reference !== null && ($reference === '' || strlen($reference) > 255 || $reference === $payment->provider_transaction_id)) {
            return false;
        }
        if ($refund->provider_refund_id !== null && $refund->provider_refund_id !== $reference) {
            return false;
        }
        if ($refund->provider_refund_id === null && $observation->refundAttemptKey !== $attemptKey) {
            return false;
        }
        if ($reference === null) {
            return $observation->status === 'refund_rejected_final';
        }

        return ! Refund::query()->where('tenant_id', $refund->tenant_id)
            ->where('payment_id', $payment->id)->where('id', '!=', $refund->id)
            ->where('provider_refund_id', $reference)->exists();
    }
}
