<?php

declare(strict_types=1);

namespace Modules\Subscription\App\Contracts;

interface SubscriptionFinanceReviewInterface
{
    public function queue(): array;

    public function requestRefundReview(int $tenantId, int $invoiceId, int $actor, array $input): array;

    public function approveRefundReview(int $tenantId, int $id, int $actor): array;
}
