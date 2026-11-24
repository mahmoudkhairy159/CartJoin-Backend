<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Models\PaymentGateway;
use Modules\Subscription\App\Enums\SubscriptionStatus;
use Modules\Subscription\App\Models\SubscriptionProviderObservation;
use Modules\Subscription\App\Repositories\SubscriptionRepository;

final readonly class SubscriptionFinanceReview
{
    public function __construct(private SubscriptionRepository $billing, private PaymobGateway $paymob) {}

    public function queue(): array
    {
        $sessions = DB::table('subscription_payment_attempts as sessions')->join('subscription_invoices as invoices', function ($join): void {
            $join->on('sessions.invoice_id', '=', 'invoices.id')->on('sessions.tenant_id', '=', 'invoices.tenant_id');
        })->whereNull('sessions.resolved_at')->oldest('sessions.created_at')->limit(100)
            ->get(['sessions.tenant_id', 'sessions.invoice_id', 'sessions.status', 'sessions.created_at', 'invoices.number']);

        return ['cycle_last_seen' => Cache::get('subscriptions:cycles:last-seen'), 'sessions' => $sessions, 'unmatched_observations' => SubscriptionProviderObservation::query()
            ->where(fn ($query) => $query->whereNull('processed_at')->orWhereNotNull('review_reason'))->oldest()->limit(100)
            ->get(['id', 'provider_order_id', 'provider_transaction_id', 'event_type', 'amount', 'currency_code', 'review_reason', 'created_at']),
            'refund_reviews' => DB::table('subscription_refund_reviews')->whereNull('approved_at')->oldest()->limit(100)->get()];
    }

    public function requestRefundReview(int $tenantId, int $invoiceId, int $actor, array $input): array
    {
        return DB::transaction(function () use ($tenantId, $invoiceId, $actor, $input): array {
            $this->billing->lockTenant($tenantId);
            $this->billing->invoice($tenantId, $invoiceId, true);
            $this->capture($tenantId, $invoiceId, $input['capture_reference']);
            $id = DB::table('subscription_refund_reviews')->insertGetId([
                'tenant_id' => $tenantId, 'invoice_id' => $invoiceId, 'requested_by' => $actor,
                ...$input, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->billing->audit($tenantId, 'refund_evidence_submitted', ['invoice_id' => $invoiceId, 'review_id' => $id]);

            return ['id' => $id];
        }, 3);
    }

    public function approveRefundReview(int $tenantId, int $id, int $actor): array
    {
        $review = $this->review($tenantId, $id);
        abort_if((int) $review->requested_by === $actor, 403);
        if ($review->approved_at !== null) {
            return ['id' => $id, 'approved' => true];
        }
        $capture = $this->capture($tenantId, (int) $review->invoice_id, $review->capture_reference);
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
            $review = $this->review($tenantId, $id, true);
            if ($review->approved_at !== null) {
                return ['id' => $id, 'approved' => true];
            }
            $invoice = $this->billing->invoice($tenantId, (int) $review->invoice_id, true);
            $capture = $this->capture($tenantId, (int) $invoice->id, $review->capture_reference);
            abort_unless($observation['currency'] === $capture->currency_code, 409);
            $prior = DB::table('subscription_refund_reviews')->where('tenant_id', $tenantId)
                ->where('capture_reference', $review->capture_reference)->whereNotNull('approved_at')->sum('amount');
            $refunded = bcadd((string) $prior, (string) $review->amount, 2);
            abort_if(bccomp($refunded, (string) $capture->amount, 2) > 0, 409);
            DB::table('subscription_refund_reviews')->where('tenant_id', $tenantId)->where('id', $id)
                ->update(['approved_by' => $actor, 'approved_at' => now(), 'updated_at' => now()]);

            $subscription = $this->billing->subscription($tenantId, true);
            if ($subscription !== null && $invoice->payment_reference === 'paymob:'.$review->capture_reference
                && bccomp($refunded, (string) $capture->amount, 2) === 0) {
                if ((int) $subscription->prepaid_invoice_id === (int) $invoice->id) {
                    $subscription->update(['prepaid_invoice_id' => null, 'terms_revision' => $subscription->terms_revision + 1]);
                } elseif ((int) $subscription->plan_id === (int) $invoice->plan_id
                    && ($subscription->period_ends_at->equalTo($invoice->period_ends_at)
                        || (($invoice->request_snapshot['period_starts_on_settlement'] ?? false) && $invoice->paid_at !== null
                            && $subscription->period_starts_at->equalTo($invoice->paid_at)))) {
                    $subscription->update(['status' => SubscriptionStatus::SUSPENDED, 'exception_code' => 'term_funding_reversed',
                        'terms_revision' => $subscription->terms_revision + 1]);
                }
            }
            if (bccomp($refunded, (string) $capture->amount, 2) === 0) {
                SubscriptionProviderObservation::query()->where('provider_transaction_id', $review->capture_reference)
                    ->where('event_type', 'payment.succeeded')->update(['review_reason' => null]);
            }
            SubscriptionProviderObservation::query()->where('provider_transaction_id', $review->refund_reference)
                ->where('event_type', 'payment.refunded')->update(['review_reason' => null]);
            $this->billing->audit($tenantId, 'refund_evidence_verified', ['invoice_id' => $invoice->id, 'review_id' => $id]);

            return ['id' => $id, 'approved' => true];
        }, 3);
    }

    private function review(int $tenantId, int $id, bool $lock = false): object
    {
        return DB::table('subscription_refund_reviews')->where('tenant_id', $tenantId)->where('id', $id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first() ?? abort(404);
    }

    private function capture(int $tenantId, int $invoiceId, string $reference): object
    {
        return DB::table('subscription_provider_observations as observations')->join('subscription_payment_attempts as sessions',
            'sessions.provider_order_id', '=', 'observations.provider_order_id')->where('sessions.tenant_id', $tenantId)
            ->where('sessions.invoice_id', $invoiceId)->where('observations.provider_transaction_id', $reference)
            ->where('observations.event_type', 'payment.succeeded')->first(['observations.amount', 'observations.currency_code', 'sessions.integration_id']) ?? abort(404);
    }
}
