<?php

declare(strict_types=1);

namespace Modules\Refund\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentEvent;
use Modules\Payment\App\Reconciliation\CaseLedger;
use Modules\Payment\App\Reconciliation\ReconciliationCase;
use Modules\Payment\App\Reconciliation\ReconciliationKind;
use Modules\Payment\App\Reconciliation\ReconciliationState;
use Modules\Refund\App\Contracts\RefundReconciliationRepositoryInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;

final readonly class RefundReconciliationRepository implements RefundReconciliationRepositoryInterface
{
    public function __construct(private CaseLedger $ledger) {}

    public function hasPayment(ReconciliationCase $case): bool
    {
        return Payment::query()->where('tenant_id', $case->tenant_id)->whereKey($case->payment_id)->exists();
    }

    public function lockPayment(ReconciliationCase $case): ?Payment
    {
        return Payment::query()->where('tenant_id', $case->tenant_id)->lockForUpdate()->find($case->payment_id);
    }

    public function requireRefund(ReconciliationCase $case): Refund
    {
        return $this->scopedRefund($case)->firstOrFail();
    }

    public function lockRefund(ReconciliationCase $case): ?Refund
    {
        return $this->scopedRefund($case)->lockForUpdate()->first();
    }

    private function scopedRefund(ReconciliationCase $case): Builder
    {
        return Refund::query()->where('tenant_id', $case->tenant_id)->where('order_id', $case->order_id)
            ->where('payment_id', $case->payment_id)->whereKey($case->refund_id);
    }

    public function acknowledgedCases(Refund $refund, Payment $payment): Collection
    {
        $events = PaymentEvent::query()->where('tenant_id', $refund->tenant_id)->where('provider', $payment->provider->value)
            ->where('provider_event_id', $refund->provider_refund_id)->select('id');

        return $this->replayableCases((int) $refund->tenant_id)->where('payment_id', $payment->id)
            ->whereIn('payment_event_id', $events)->orderBy('id')->limit(10)->get();
    }

    public function retainedCases(int $tenantId): Collection
    {
        return $this->replayableCases($tenantId)->whereExists(fn ($known) => $known->selectRaw('1')
            ->from('payment_events')
            ->join('refunds as acknowledged', function ($join): void {
                $join->on('acknowledged.tenant_id', 'payment_events.tenant_id')
                    ->on('acknowledged.provider_refund_id', 'payment_events.provider_event_id');
            })
            ->whereColumn('payment_events.id', 'refund_reconciliation_cases.payment_event_id')
            ->whereColumn('payment_events.tenant_id', 'refund_reconciliation_cases.tenant_id')
            ->whereColumn('acknowledged.payment_id', 'refund_reconciliation_cases.payment_id')
            ->where('acknowledged.status', RefundStatus::PENDING->value))
            ->orderBy('updated_at')->orderBy('id')->limit(50)->get();
    }

    private function replayableCases(int $tenantId): Builder
    {
        return $this->ledger->query('refund')->where('tenant_id', $tenantId)
            ->where('kind', ReconciliationKind::REFUND_EVENT_REVIEW->value)->where('attempts', '<', 3)
            ->whereIn('state', [ReconciliationState::NEEDS_REVIEW->value, ReconciliationState::WAITING_FOR_EVIDENCE->value])
            ->whereNull('lease_token');
    }

    public function lockObservedRefund(ReconciliationCase $case, ?string $reference, ?int $attemptRefundId): ?Refund
    {
        if ($reference === null && $attemptRefundId === null) {
            return null;
        }

        $refunds = Refund::query()->where('tenant_id', $case->tenant_id)->where('payment_id', $case->payment_id)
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
}
