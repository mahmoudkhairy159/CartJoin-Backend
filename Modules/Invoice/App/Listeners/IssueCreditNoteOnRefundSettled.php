<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Exceptions\InvoiceNotFoundForRefundException;
use Modules\Refund\App\Events\RefundSucceeded;

/**
 * Consume RefundSucceeded after commit and issue exactly one credit note per
 * settled refund (REQ-078-009, REQ-078-010).
 *
 * $afterCommit = true is mandatory: RefundSucceeded is dispatched inside
 * RefundService's own DB::transaction() (settle() / markSucceeded() /
 * settleWalletDestination()) — a synchronous or pre-commit listener could
 * issue a credit note against a refund that subsequently rolls back.
 *
 * A missing parent invoice (invoicing disabled for this tenant, or the order
 * predates the module) is a documented edge case, not a failure: this
 * listener logs and returns instead of throwing, so the queue worker never
 * retry-loops on a permanently-unresolvable condition.
 */
class IssueCreditNoteOnRefundSettled implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 3;

    public int $backoff = 10;

    public bool $afterCommit = true;

    public function __construct(
        private readonly CreditNoteServiceInterface $creditNoteService,
    ) {}

    public function handle(RefundSucceeded $event): void
    {
        $refund = $event->refund;

        try {
            $this->creditNoteService->issueForRefund($refund);
        } catch (InvoiceNotFoundForRefundException $e) {
            Log::info('Credit note issuance skipped — no invoice exists for this order yet.', [
                'refund_id' => $e->refundId,
                'order_id' => $e->orderId,
            ]);
        }
    }
}
