<?php

declare(strict_types=1);

namespace Modules\Payment\App\Contracts;

use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Models\Invoice;

interface PaymentOperationInterface
{
    /** Record the first initiation with the checkout, before committing. */
    public function stage(Invoice $invoice, ?string $provider): void;

    /** Local, read-only state for an already authorized invoice. */
    public function status(Invoice $invoice): ?PaymentInitiationResult;

    /** @return array{payment_status: ?string, can_retry: bool} */
    public function summary(Invoice $invoice): array;

    /**
     * @param  list<Invoice>  $invoices  Already authorized checkout invoices.
     * @return array<int, array{payment_status: ?string, can_retry: bool}> Keyed by invoice ID.
     */
    public function summaries(int $tenantId, array $invoices): array;

    public function canRetry(Invoice $invoice): bool;
}
