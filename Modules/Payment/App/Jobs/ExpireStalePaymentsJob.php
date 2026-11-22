<?php

declare(strict_types=1);

namespace Modules\Payment\App\Jobs;

use App\Contracts\Tenancy\ServicesExistingTenantObligations;
use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\Payment\App\Contracts\PaymentServiceInterface;

/**
 * BE-3: expire abandoned hosted attempts.
 *
 * Fan-out child (one per tenant, scheduled every five minutes on the
 * maintenance queue with withoutOverlapping + onOneServer — registered in
 * PaymentServiceProvider::boot like payment-reconciliation-work).
 *
 * For every PENDING online payment whose intent's expires_at has passed the
 * service runs a real provider inquiry FIRST:
 *  - paid  → the payment is processed through the exact webhook success path
 *    (idempotent) and the invoice is finalised by the normal listeners;
 *  - definitely not paid → the payment becomes EXPIRED, the intent is
 *    cancelled and the stock/wallet/gift-card/loyalty holds are released
 *    through OrderServiceInterface::releasePaymentHolds; the invoice stays
 *    payable so the buyer can start a new attempt;
 *  - unknown → left untouched and retried on the next tick under the BE-1
 *    attempt-cap pattern (config payment.expiry_inquiry_max_attempts), with
 *    a hosted_attempt_unknown reconciliation case as the dead letter.
 */
class ExpireStalePaymentsJob implements ShouldQueue, ServicesExistingTenantObligations
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 1;

    public int $timeout = 300;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function handle(PaymentServiceInterface $paymentService): void
    {
        $paymentService->expireStalePayments($this->tenantId);
    }
}
