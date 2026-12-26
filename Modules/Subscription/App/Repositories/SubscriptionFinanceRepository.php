<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Repositories;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Subscription\App\Contracts\SubscriptionFinanceRepositoryInterface;
use Modules\Subscription\App\Models\SubscriptionProviderObservation;
use stdClass;

final class SubscriptionFinanceRepository extends CustomBaseRepository implements SubscriptionFinanceRepositoryInterface
{
    public function model(): string
    {
        return SubscriptionProviderObservation::class;
    }

    public function unresolvedSessions(): Collection
    {
        return DB::table('subscription_payment_attempts as sessions')->join('subscription_invoices as invoices', function ($join): void {
            $join->on('sessions.invoice_id', '=', 'invoices.id')->on('sessions.tenant_id', '=', 'invoices.tenant_id');
        })->whereNull('sessions.resolved_at')->oldest('sessions.created_at')->limit(100)
            ->get(['sessions.tenant_id', 'sessions.invoice_id', 'sessions.status', 'sessions.created_at', 'invoices.number']);
    }

    public function unmatchedObservations(): Collection
    {
        return $this->model->newQuery()->where(fn ($query) => $query->whereNull('processed_at')->orWhereNotNull('review_reason'))
            ->oldest()->limit(100)->get(['id', 'provider_order_id', 'provider_transaction_id', 'event_type', 'amount',
                'currency_code', 'review_reason', 'created_at']);
    }

    public function pendingRefundReviews(): Collection
    {
        return DB::table('subscription_refund_reviews')->whereNull('approved_at')->oldest()->limit(100)->get();
    }

    public function requestRefundReview(int $tenantId, int $invoiceId, int $actor, array $input): int
    {
        return DB::table('subscription_refund_reviews')->insertGetId([
            'tenant_id' => $tenantId, 'invoice_id' => $invoiceId, 'requested_by' => $actor,
            'capture_reference' => $input['capture_reference'], 'refund_reference' => $input['refund_reference'],
            'amount' => $input['amount'], 'reason' => $input['reason'], 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function refundReview(int $tenantId, int $id, bool $lock = false): ?stdClass
    {
        return DB::table('subscription_refund_reviews')->where('tenant_id', $tenantId)->where('id', $id)
            ->when($lock, fn ($query) => $query->lockForUpdate())->first();
    }

    public function capture(int $tenantId, int $invoiceId, string $reference): ?stdClass
    {
        return DB::table('subscription_provider_observations as observations')->join('subscription_payment_attempts as sessions',
            'sessions.provider_order_id', '=', 'observations.provider_order_id')->where('sessions.tenant_id', $tenantId)
            ->where('sessions.invoice_id', $invoiceId)->where('observations.provider_transaction_id', $reference)
            ->where('observations.event_type', 'payment.succeeded')->first(['observations.amount', 'observations.currency_code', 'sessions.integration_id']);
    }

    public function approvedRefundTotal(int $tenantId, string $reference): string
    {
        return (string) DB::table('subscription_refund_reviews')->where('tenant_id', $tenantId)
            ->where('capture_reference', $reference)->whereNotNull('approved_at')->sum('amount');
    }

    public function approveRefund(int $tenantId, int $id, int $actor): void
    {
        $approved = DB::table('subscription_refund_reviews')->where('tenant_id', $tenantId)->where('id', $id)
            ->whereNull('approved_at')->update(['approved_by' => $actor, 'approved_at' => now(), 'updated_at' => now()]);
        if ($approved !== 1) {
            throw new \RuntimeException('Subscription refund approval was rejected.');
        }
    }

    public function clearReviewedEvent(int $tenantId, int $invoiceId, string $transactionId, string $eventType): void
    {
        $orders = DB::table('subscription_payment_attempts')->where('tenant_id', $tenantId)
            ->where('invoice_id', $invoiceId)->select('provider_order_id');
        $this->model->newQuery()->whereIn('provider_order_id', $orders)
            ->where('provider_transaction_id', $transactionId)->where('event_type', $eventType)->update(['review_reason' => null]);
    }

    public function retryableObservationIds(): array
    {
        return $this->model->newQuery()->whereNull('processed_at')->where('retry_at', '<=', now())
            ->orderBy('id')->limit(100)->pluck('id')->all();
    }

    public function observation(int $id, bool $lock = false): SubscriptionProviderObservation
    {
        return $this->model->newQuery()->when($lock, fn ($query) => $query->lockForUpdate())->findOrFail($id);
    }

    public function retainObservation(string $transactionId, string $eventType, array $attributes): SubscriptionProviderObservation
    {
        $observation = $this->model->newQuery()->firstOrCreate([
            'provider_transaction_id' => $transactionId, 'event_type' => $eventType,
        ], $attributes);
        if (! $observation->exists) {
            throw new \RuntimeException('SubscriptionProviderObservation write was rejected.');
        }

        return $observation;
    }

    public function saveObservation(SubscriptionProviderObservation $observation, array $changes): void
    {
        if (! $observation->update($changes)) {
            throw new \RuntimeException('SubscriptionProviderObservation write was rejected.');
        }
    }
}
