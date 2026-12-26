<?php

declare(strict_types=1);

namespace Modules\Refund\App\Contracts;

use Illuminate\Support\Collection;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Reconciliation\ReconciliationCase;
use Modules\Refund\App\Models\Refund;

interface RefundReconciliationRepositoryInterface
{
    public function hasPayment(ReconciliationCase $case): bool;

    public function lockPayment(ReconciliationCase $case): ?Payment;

    public function requireRefund(ReconciliationCase $case): Refund;

    public function lockRefund(ReconciliationCase $case): ?Refund;

    public function acknowledgedCases(Refund $refund, Payment $payment): Collection;

    public function retainedCases(int $tenantId): Collection;

    public function lockObservedRefund(ReconciliationCase $case, ?string $reference, ?int $attemptRefundId): ?Refund;
}
