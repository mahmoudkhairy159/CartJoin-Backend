<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Events\OrderConfirmed;

/**
 * BE-2 item 1, settlement path #4: COD order confirmation.
 *
 * A COD (or any manually-confirmed) order can reach `confirmed` through
 * `OrderService::updateStatus()` — a tenant/vendor confirmation — without a
 * payment approval ever firing `PaymentSucceeded`. Since the numberless
 * DRAFT becomes a legal document on the first settlement path, order
 * confirmation is such a path: this listener finalises the invoice.
 *
 * `finalize()` is idempotent and statuses guard it, so the common online
 * path (payment already finalised the invoice) is a cheap no-op here.
 *
 * Queued + afterCommit: OrderConfirmed is dispatched inside OrderService's
 * transaction, and finalisation allocates a sequence number that must not
 * be consumed by a rolled-back confirmation.
 */
class FinalizeInvoiceOnOrderConfirmed implements ShouldQueue
{
    use InteractsWithQueue;

    public string $queue = 'default';

    public int $tries = 3;

    public bool $afterCommit = true;

    public function __construct(
        private readonly InvoiceServiceInterface $invoiceService,
    ) {}

    public function handle(OrderConfirmed $event): void
    {
        $invoiceId = $event->order->invoice_id;

        if ($invoiceId === null) {
            return;
        }

        /** @var Invoice|null $invoice */
        $invoice = Invoice::query()->where('tenant_id', $event->order->tenant_id)->find($invoiceId);

        if ($invoice === null || $invoice->status->value !== InvoiceStatus::DRAFT->value) {
            return;
        }

        try {
            $this->invoiceService->finalize($invoice);
        } catch (\Throwable $e) {
            // Finalisation is idempotent and guarded; a failure here is
            // operational (lock timeout, generator error) — retry via queue.
            Log::warning('FinalizeInvoiceOnOrderConfirmed: finalisation failed, retrying.', [
                'invoice_id' => $invoiceId,
                'order_id' => $event->order->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
