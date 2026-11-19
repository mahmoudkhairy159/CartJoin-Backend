<?php

declare(strict_types=1);

namespace Modules\Payment\App\Services;

use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Reconciliation\CaseCheck;
use Modules\Payment\App\Reconciliation\CaseCheckResult;
use Modules\Payment\App\Reconciliation\CaseLedger;
use Modules\Payment\App\Reconciliation\ProviderReconciliationEvidenceInterface;
use Modules\Payment\App\Reconciliation\ReconciliationCase;

final readonly class PaymentReconciliationCheck implements CaseCheck
{
    public function __construct(
        private PaymentService $payments,
        private PaymentDeclineRecovery $declines,
        private ProviderReconciliationEvidenceInterface $evidence,
        private CaseLedger $ledger,
    ) {}

    public function recordUnpublishedIntent(PaymentIntent $intent, string $reason): void
    {
        $this->ledger->open('payment', (int) $intent->tenant_id, 'hosted_attempt_unknown', 'intent:'.$intent->id, [
            'payment_intent_id' => $intent->id,
            'invoice_id' => $intent->invoice_id,
            'order_id' => $intent->order_id,
            'provider' => $intent->provider,
            'amount' => $intent->amount,
            'currency_id' => $intent->currency_id,
        ], $reason);
    }

    public function check(ReconciliationCase $case, ?int $eventId, ?string $reference): CaseCheckResult
    {
        if (in_array($case->kind, ['decline_cleanup', 'decline_invoice_finalization'], true)) {
            return $this->declines->check($case);
        }
        if (! in_array($case->kind, ['hosted_attempt_unknown', 'payment_event_review'], true)) {
            return new CaseCheckResult('needs_review', 'case_kind_unavailable');
        }
        if ($eventId !== null || ($reference === null && $case->payment_event_id !== null)) {
            return $this->payments->reconcileRetainedObservation($case, $eventId ?? (int) $case->payment_event_id);
        }

        $observation = $this->evidence->lookup($case, $reference);

        return $observation === null ? new CaseCheckResult('needs_review', 'authoritative_provider_evidence_unavailable')
            : $this->payments->reconcileProviderObservation($case, $observation);
    }
}
