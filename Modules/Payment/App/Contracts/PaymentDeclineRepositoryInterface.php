<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Illuminate\Database\Eloquent\Collection;
use Modules\Payment\App\Reconciliation\ReconciliationCase;

interface PaymentDeclineRepositoryInterface
{
    public function declineForInvoice(int $tenantId, int $invoiceId): ?ReconciliationCase;

    public function pendingOrderDecline(int $tenantId, int $orderId): bool;

    public function dueDeclines(int $tenantId, ?int $paymentId = null): Collection;
}
