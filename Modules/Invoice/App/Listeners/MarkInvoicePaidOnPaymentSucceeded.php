<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Payment\App\Events\PaymentSucceeded;

/**
 * 079-multi-vendor-checkout: replaces 078's `IssueInvoiceOnOrderPaid` —
 * issuance now happens at checkout time (see
 * `InvoiceService::issueForOrders()`, called from `CheckoutService`), not
 * on payment capture. What payment capture still needs to do is transition
 * the invoice and every one of its child orders to paid, atomically
 * (REQ-079-007) — there must never be an observable state where the
 * invoice is paid but a child order isn't, or vice versa.
 *
 * Queued + `$afterCommit = true`: runs after PaymentService's own
 * transaction has committed, so this never races the payment row itself
 * being persisted.
 */
class MarkInvoicePaidOnPaymentSucceeded implements ShouldQueue
{
    use InteractsWithQueue;

    public string $queue = 'default';

    public bool $afterCommit = true;

    public function handle(PaymentSucceeded $event): void
    {
        $invoiceId = $event->payment->invoice_id;

        if ($invoiceId === null) {
            // This payment targets a single order directly (not a
            // checkout-originated, invoice-level payment) — nothing for
            // Invoice to do.
            return;
        }

        DB::transaction(function () use ($invoiceId, $event): void {
            /** @var Invoice|null $invoice */
            $invoice = Invoice::where('id', $invoiceId)->lockForUpdate()->first();

            if ($invoice === null) {
                Log::warning('MarkInvoicePaidOnPaymentSucceeded: invoice no longer exists, skipping.', [
                    'invoice_id' => $invoiceId,
                    'payment_id' => $event->payment->id,
                ]);

                return;
            }

            $invoice->orders()->update([
                'status' => OrderStatus::CONFIRMED,
                'payment_status' => OrderPaymentStatus::PAID,
                'paid_at' => now(),
            ]);

            $invoice->forceFill([
                'status' => InvoiceStatus::PAID,
                'paid_at' => now(),
            ])->save();
        });
    }
}
