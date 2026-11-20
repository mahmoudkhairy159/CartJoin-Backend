<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\OrderStatusCode;
use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Payment\App\Reconciliation\CaseLedger;

/**
 * 079-multi-vendor-checkout: replaces 078's `IssueInvoiceOnOrderPaid` —
 * issuance now happens at checkout time (see
 * `InvoiceService::issueForOrders()`, called from `CheckoutService`), not
 * on payment capture.
 *
 * BE-2 items 1 + 2: a capture is a *settlement path*. On the first one the
 * numberless DRAFT is finalised (numbered, ISSUED) by the idempotent
 * `InvoiceService::finalize()`; amounts are then recomputed from the
 * payment ledger, and the status decision is **amount-driven** — never a
 * blind flip:
 *
 *  - `amount_paid >= payable` (grand_total − amount_credited) → PAID
 *  - `0 < amount_paid < payable`                             → PARTIALLY_PAID
 *  - `amount_paid > payable`                                 → PAID **and** an
 *    `overpayment` reconciliation case for a human to resolve.
 *
 * This listener settles the invoice and reconciles coupon usage. Child orders are
 * confirmed by Payment's synchronous `ConfirmOrderOnPaymentSucceeded`,
 * which drives `OrderService::confirmOrder()` per order (inventory
 * confirmation, wallet/gift-card/loyalty capture, status history and the
 * `OrderConfirmed` event) — a mass `orders.status = confirmed` update here
 * would bypass all of that. As defence in depth it does mirror
 * `payment_status = paid` onto any child order that still isn't marked
 * paid, but only when the invoice itself reached PAID (a query-builder
 * update on `payment_status`/`paid_at` only, never on `status`).
 *
 * Queued + `$afterCommit = true`: runs after PaymentService's own
 * transaction has committed, so it never races the payment row being
 * persisted. Because the Payment listener is synchronous and this one is
 * queued, either execution order must be safe — every write below is
 * idempotent (status guard + "not yet paid" predicate).
 */
class MarkInvoicePaidOnPaymentSucceeded implements ShouldQueue
{
    use InteractsWithQueue;

    public string $queue = 'default';

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 60, 120];

    public bool $afterCommit = true;

    public function __construct(
        private readonly InvoiceServiceInterface $invoiceService,
        private readonly CaseLedger $cases,
    ) {}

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
            DB::table('tenants')->where('id', $event->payment->tenant_id)->lockForUpdate()->first();
            /** @var Invoice|null $invoice */
            $invoice = Invoice::where('tenant_id', $event->payment->tenant_id)->whereKey($invoiceId)->lockForUpdate()->first();

            if ($invoice === null) {
                Log::warning('MarkInvoicePaidOnPaymentSucceeded: invoice no longer exists, skipping.', [
                    'invoice_id' => $invoiceId,
                    'payment_id' => $event->payment->id,
                ]);

                return;
            }

            $now = now();

            // Only DRAFT/ISSUED/PARTIALLY_PAID may be settled by a payment
            // capture. This listener is queued, so it can land *after* the
            // invoice already reached a terminal or adjustment state
            // (cancelled by CancelInvoiceWhenAllOrdersCancelled, or credited
            // by CreditNoteService). Overwriting one of those would
            // resurrect a cancelled invoice as `paid` while its only order
            // sits in `cancelled` — the order/invoice divergence REQ-079-007
            // forbids. `status` is cast to InvoiceStatus, so compare the
            // backing value.
            if (! in_array($invoice->status->value, InvoiceStatus::payableValues(), true)) {
                Log::info('MarkInvoicePaidOnPaymentSucceeded: invoice is no longer payable, leaving status untouched.', [
                    'invoice_id' => $invoice->id,
                    'payment_id' => $event->payment->id,
                    'current_status' => $invoice->status->value,
                ]);

                $this->reconcileCoupon($invoice);

                return;
            }

            // Settlement path #1: a DRAFT becomes a numbered, ISSUED
            // document before any paid-state decision. Idempotent.
            $invoice = $this->invoiceService->finalize($invoice);

            // Amount check (BE-2 item 2): recompute from the ledgers under
            // this same lock, then decide on bcmath comparisons only.
            $invoice = $this->invoiceService->recalculateAmounts($invoice);

            $amountPaid = (string) $invoice->amount_paid;
            $payable = $invoice->payableTotal();

            if (bccomp($amountPaid, $payable, 2) >= 0) {
                if (bccomp($amountPaid, $payable, 2) > 0) {
                    $this->openOverpaymentCase($invoice, bcsub($amountPaid, $payable, 2));
                }

                $invoice->forceFill([
                    'status' => InvoiceStatus::PAID,
                    'paid_at' => $invoice->paid_at ?? $now,
                ])->save();

                // Defence in depth: only the payment flag, never `status` —
                // the order state machine belongs to OrderService::confirmOrder().
                // Mirrored only on a genuinely PAID invoice: a partial
                // capture must not mark children paid.
                Order::query()
                    ->where('invoice_id', $invoice->id)
                    ->where('tenant_id', $invoice->tenant_id)
                    ->where('status', '!=', OrderStatusCode::CANCELLED->value)
                    ->whereNotIn('payment_status', [PaymentStatusCode::PAID->value, PaymentStatusCode::PARTIAL_REFUND->value, PaymentStatusCode::REFUNDED->value])
                    ->update([
                        'payment_status' => PaymentStatusCode::PAID->value,
                        'paid_at' => $now,
                        'settlement_requested_at' => $now,
                    ]);
            } elseif (bccomp($amountPaid, '0.00', 2) > 0) {
                $invoice->forceFill([
                    'status' => InvoiceStatus::PARTIALLY_PAID,
                    'paid_at' => $invoice->paid_at ?? $now,
                ])->save();
            } else {
                // A zero-amount event against a non-zero payable moves
                // nothing (audit M2: never set PAID without an amount check).
                Log::info('MarkInvoicePaidOnPaymentSucceeded: captured amount is zero, invoice stays unsettled.', [
                    'invoice_id' => $invoice->id,
                    'payment_id' => $event->payment->id,
                ]);
            }

            // Redemption uses the benefiting children's payment evidence.
            $this->reconcileCoupon($invoice);
        });
    }

    private function openOverpaymentCase(Invoice $invoice, string $excess): void
    {
        $this->cases->open(
            'payment',
            (int) $invoice->tenant_id,
            'overpayment',
            'invoice:'.$invoice->id,
            [
                'invoice_id' => (int) $invoice->id,
                'amount' => $excess,
                'currency_id' => (int) $invoice->currency_id,
            ],
            'invoice_overpaid',
        );
    }

    private function reconcileCoupon(Invoice $invoice): void
    {
        if (app()->bound(CouponRedemptionServiceInterface::class)) {
            app(CouponRedemptionServiceInterface::class)->reconcileForInvoice((int) $invoice->tenant_id, (int) $invoice->id);
        }
    }
}
