<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Listeners;

use Modules\Order\App\Enums\OrderStatusCode;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Exceptions\InvalidInvoiceTransitionException;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Models\Order;

/**
 * 079-multi-vendor-checkout: keep the umbrella invoice's state consistent
 * with its child orders on the failure/cancellation side.
 *
 * When the LAST non-cancelled child order of a DRAFT/ISSUED invoice is
 * cancelled (payment failed/cancelled → OrderService::failOrder(), or an
 * explicit cancellation before payment), the invoice can never be paid and
 * is moved to CANCELLED via InvoiceService::cancel(). A PAID invoice is
 * left untouched — refunds of paid orders are represented by credit notes,
 * never by cancelling the invoice (REQ-078-007). While at least one
 * sibling order is still live, the invoice stays as-is.
 *
 * Queued + after-commit: OrderCancelled is dispatched inside OrderService's
 * transaction; reading child-order status before that commit could see a
 * stale row. Idempotent — a second delivery finds the invoice already
 * cancelled and returns.
 */
class CancelInvoiceWhenAllOrdersCancelled implements ShouldQueue
{
    use InteractsWithQueue;

    public string $queue = 'default';

    public int $tries = 3;

    public bool $afterCommit = true;

    public function __construct(
        private readonly InvoiceServiceInterface $invoiceService,
    ) {}

    public function handle(OrderCancelled $event): void
    {
        $invoiceId = $event->order->invoice_id;

        if ($invoiceId === null) {
            return;
        }

        /** @var Invoice|null $invoice */
        $invoice = Invoice::query()->find($invoiceId);

        if ($invoice === null) {
            return;
        }

        if (! in_array($invoice->status->value, InvoiceStatus::cancellableValues(), true)) {
            // PAID / CANCELLED / CREDITED — nothing to do; paid invoices
            // are reversed through credit notes only.
            return;
        }

        $liveSiblings = Order::query()
            ->where('invoice_id', $invoice->id)
            ->where('tenant_id', $invoice->tenant_id)
            ->where('status', '!=', OrderStatusCode::CANCELLED->value)
            ->exists();

        if ($liveSiblings) {
            return;
        }

        try {
            $this->invoiceService->cancel(
                $invoice,
                'All child orders cancelled (last: order #'.$event->order->id.'). '.$event->reason,
            );
        } catch (InvalidInvoiceTransitionException $e) {
            // Raced by another delivery / an explicit cancel — already past
            // a cancellable status, which is the desired end state.
            Log::info('CancelInvoiceWhenAllOrdersCancelled: invoice no longer cancellable, skipping.', [
                'invoice_id' => $invoice->id,
                'order_id' => $event->order->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
