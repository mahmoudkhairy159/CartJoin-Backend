<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Exceptions\InvoiceNotCreditableException;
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
 * BE-2 item 4: a not-yet-creditable invoice (the mark-paid listener is
 * still queued behind this one, or it exhausted its attempts) is a
 * RETRYABLE condition — `InvoiceNotCreditableException` propagates so the
 * queue retries with capped exponential backoff. Tries/backoff raised from
 * 3×10s to 10× [30s, 2m, 5m, 10m, 15m, 30m, 1h, 2h, 4h, 8h] so a late paid
 * status still produces its credit note. A missing parent invoice
 * (invoicing disabled for this tenant, or the order predates the module)
 * remains a documented edge case, logged and dropped.
 *
 * The `EnsureCreditNotesForSettledRefundsJob` sweeper is the final safety
 * net: anything this listener permanently missed is picked up within 15
 * minutes.
 */
class IssueCreditNoteOnRefundSettled implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 10;

    /** @var list<int> Seconds — capped exponential backoff. */
    public array $backoff = [30, 120, 300, 600, 900, 1800, 3600, 7200, 14400, 28800];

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
        } catch (InvoiceNotCreditableException $e) {
            if ($e->retryable) {
                // Propagate: the queue retries with backoff (BE-2 item 4).
                throw $e;
            }

            Log::warning('Credit note issuance skipped — the invoice can never be credited.', [
                'refund_id' => (int) $refund->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
