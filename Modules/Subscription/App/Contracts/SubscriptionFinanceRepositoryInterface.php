<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Subscription\App\Models\SubscriptionProviderObservation;
use stdClass;

interface SubscriptionFinanceRepositoryInterface
{
    public function unresolvedSessions(): Collection;

    public function unmatchedObservations(): Collection;

    public function pendingRefundReviews(): Collection;

    public function requestRefundReview(int $tenantId, int $invoiceId, int $actor, array $input): int;

    public function refundReview(int $tenantId, int $id, bool $lock = false): ?stdClass;

    public function capture(int $tenantId, int $invoiceId, string $reference): ?stdClass;

    public function approvedRefundTotal(int $tenantId, string $reference): string;

    public function approveRefund(int $tenantId, int $id, int $actor): void;

    public function clearReviewedEvent(int $tenantId, int $invoiceId, string $transactionId, string $eventType): void;

    public function retryableObservationIds(): array;

    public function observation(int $id, bool $lock = false): SubscriptionProviderObservation;

    public function retainObservation(string $transactionId, string $eventType, array $attributes): SubscriptionProviderObservation;

    public function saveObservation(SubscriptionProviderObservation $observation, array $changes): void;
}
