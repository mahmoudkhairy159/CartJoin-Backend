<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Models\InvoiceSetting;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Events\PaymentSucceeded;
use Throwable;

/**
 * Auto-issues an invoice when a payment is captured (REQ-078-001..007).
 *
 * Bound to `Modules\Payment\App\Events\PaymentSucceeded` — the event
 * `PaymentService` dispatches (via `DB::afterCommit()`) once a payment
 * transitions to `succeeded`/`paid`. This is the same event Payment's own
 * `ConfirmOrderOnPaymentSucceeded` listener consumes to confirm the order,
 * so Invoice issuance and order confirmation both run off the identical
 * "payment captured" signal.
 *
 * Queued: runs after the triggering PaymentService transaction has already
 * committed, so the invoice number sequence lock (InvoiceNumberGenerator)
 * never sits on the critical path of payment capture.
 *
 * Skips (logs, does not throw) when the tenant has disabled invoicing
 * (`InvoiceSetting.is_enabled = 0`) — invoicing is tenant-optional per spec
 * Assumptions. Any other failure is logged and swallowed rather than
 * re-thrown: a stuck invoice-issuance retry must never be able to block or
 * fail a payment/order flow that has already completed.
 */
class IssueInvoiceOnOrderPaid implements ShouldQueue
{
    use InteractsWithQueue;

    public string $queue = 'default';

    public function __construct(
        protected readonly InvoiceServiceInterface $invoiceService,
    ) {}

    public function handle(PaymentSucceeded $event): void
    {
        $order = $event->payment->order;

        if (! $order instanceof Order) {
            Log::warning('IssueInvoiceOnOrderPaid: payment has no associated order, skipping.', [
                'payment_id' => $event->payment->id,
            ]);

            return;
        }

        $tenantId = (int) $order->tenant_id;

        $isEnabled = InvoiceSetting::where('tenant_id', $tenantId)->value('is_enabled');

        // No settings row yet defaults to enabled (invoice_settings.is_enabled
        // column default = 1); an explicit 0 opts the tenant out.
        if ($isEnabled !== null && (int) $isEnabled === 0) {
            Log::info('IssueInvoiceOnOrderPaid: tenant has invoicing disabled, skipping issuance.', [
                'tenant_id' => $tenantId,
                'order_id' => $order->id,
            ]);

            return;
        }

        try {
            $invoice = $this->invoiceService->issueForOrder($order);
            $this->invoiceService->render($invoice);
        } catch (Throwable $e) {
            Log::error('IssueInvoiceOnOrderPaid: failed to issue invoice for a paid order.', [
                'tenant_id' => $tenantId,
                'order_id' => $order->id,
                'payment_id' => $event->payment->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
