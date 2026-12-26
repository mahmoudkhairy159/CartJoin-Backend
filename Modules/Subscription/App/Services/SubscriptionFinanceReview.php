<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Subscription\App\Contracts\SubscriptionBillingRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionFinanceRepositoryInterface;
use Modules\Subscription\App\Contracts\SubscriptionFinanceReviewInterface;
use Modules\Subscription\App\Enums\SubscriptionStatus;

final readonly class SubscriptionFinanceReview implements SubscriptionFinanceReviewInterface
{
    public function __construct(
        private SubscriptionBillingRepositoryInterface $billing,
        private SubscriptionFinanceRepositoryInterface $finance,
        private PaymobGateway $paymob,
    ) {}

    public function queue(): array
    {
        return [
            'cycle_last_seen' => Cache::get('subscriptions:cycles:last-seen'),
            'sessions' => $this->finance->unresolvedSessions(),
            'unmatched_observations' => $this->finance->unmatchedObservations(),
            'refund_reviews' => $this->finance->pendingRefundReviews(),
        ];
    }

    public function requestRefundReview(int $tenantId, int $invoiceId, int $actor, array $input): array
    {
        return DB::transaction(function () use ($tenantId, $invoiceId, $actor, $input): array {
            $this->billing->lockTenant($tenantId);
            $this->billing->invoice($tenantId, $invoiceId, true);
            $this->finance->capture($tenantId, $invoiceId, $input['capture_reference']) ?? abort(404);
            $id = $this->finance->requestRefundReview($tenantId, $invoiceId, $actor, $input);
            $this->billing->audit($tenantId, 'refund_evidence_submitted', ['invoice_id' => $invoiceId, 'review_id' => $id]);

            return ['id' => $id];
        }, 3);
    }

    public function approveRefundReview(int $tenantId, int $id, int $actor): array
    {
        $review = $this->finance->refundReview($tenantId, $id) ?? abort(404);
        abort_if((int) $review->requested_by === $actor, 403);
        if ($review->approved_at !== null) {
            return ['id' => $id, 'approved' => true];
        }
        $capture = $this->finance->capture($tenantId, (int) $review->invoice_id, $review->capture_reference) ?? abort(404);
        $integrationId = (int) ($capture->integration_id ?? config('subscription.paymob.integration_id'));
        $gateway = new PaymentGateway(['config' => config('subscription.paymob', [])]);
        $observed = $this->paymob->lookupTransaction($gateway, null, $review->refund_reference);
        $parent = data_get($observed, 'parent_transaction.id') ?? data_get($observed, 'parent_transaction');
        $observation = is_array($observed) ? $this->paymob->handleWebhook(['obj' => $observed]) : [];
        abort_unless(is_scalar($parent) && (string) $parent === $review->capture_reference
            && (int) ($observed['integration_id'] ?? 0) === $integrationId
            && ($observation['event_type'] ?? null) === 'payment.refunded'
            && ($observation['provider_refund_id'] ?? null) === $review->refund_reference
            && bccomp((string) ($observation['amount'] ?? '0'), (string) $review->amount, 2) === 0, 409);

        return DB::transaction(function () use ($tenantId, $id, $actor, $observation): array {
            $this->billing->lockTenant($tenantId);
            $review = $this->finance->refundReview($tenantId, $id, true) ?? abort(404);
            if ($review->approved_at !== null) {
                return ['id' => $id, 'approved' => true];
            }
            $invoice = $this->billing->invoice($tenantId, (int) $review->invoice_id, true);
            $capture = $this->finance->capture($tenantId, (int) $invoice->id, $review->capture_reference) ?? abort(404);
            abort_unless($observation['currency'] === $capture->currency_code, 409);
            $prior = $this->finance->approvedRefundTotal($tenantId, $review->capture_reference);
            $refunded = bcadd((string) $prior, (string) $review->amount, 2);
            abort_if(bccomp($refunded, (string) $capture->amount, 2) > 0, 409);
            $this->finance->approveRefund($tenantId, $id, $actor);

            $subscription = $this->billing->subscription($tenantId, true);
            if ($subscription !== null && (int) $invoice->subscription_id === (int) $subscription->id
                && $invoice->payment_reference === 'paymob:'.$review->capture_reference
                && bccomp($refunded, (string) $capture->amount, 2) === 0) {
                if ((int) $subscription->prepaid_invoice_id === (int) $invoice->id) {
                    $this->billing->saveTerms($subscription, ['prepaid_invoice_id' => null, 'terms_revision' => $subscription->terms_revision + 1]);
                } elseif ((int) $subscription->plan_id === (int) $invoice->plan_id
                    && ($subscription->period_ends_at->equalTo($invoice->period_ends_at)
                        || (($invoice->request_snapshot['period_starts_on_settlement'] ?? false) && $invoice->paid_at !== null
                            && $subscription->period_starts_at->equalTo($invoice->paid_at)))) {
                    $this->billing->saveTerms($subscription, ['status' => SubscriptionStatus::SUSPENDED, 'exception_code' => 'term_funding_reversed',
                        'terms_revision' => $subscription->terms_revision + 1]);
                }
            }
            if (bccomp($refunded, (string) $capture->amount, 2) === 0) {
                $this->finance->clearReviewedEvent($tenantId, (int) $invoice->id, $review->capture_reference, 'payment.succeeded');
            }
            $this->finance->clearReviewedEvent($tenantId, (int) $invoice->id, $review->refund_reference, 'payment.refunded');
            $this->billing->audit($tenantId, 'refund_evidence_verified', ['invoice_id' => $invoice->id, 'review_id' => $id]);

            return ['id' => $id, 'approved' => true];
        }, 3);
    }
}
