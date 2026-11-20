<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Listeners;

use Modules\Order\App\Enums\PaymentStatusCode;
use Modules\Order\App\Enums\OrderStatusCode;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Coupon\App\Contracts\CouponRedemptionServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\Invoice;
use Modules\Order\App\Enums\OrderStatus;
use Modules\Order\App\Enums\PaymentStatus as OrderPaymentStatus;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Events\PaymentSucceeded;

/**
 * 079-multi-vendor-checkout: replaces 078's `IssueInvoiceOnOrderPaid` —
 * issuance now happens at checkout time (see
 * `InvoiceService::issueForOrders()`, called from `CheckoutService`), not
 * on payment capture. What payment capture still needs to do is move the
 * umbrella invoice to `paid` (REQ-079-007).
 *
 * This listener settles the invoice and reconciles coupon usage. Child orders are
 * confirmed by Payment's synchronous `ConfirmOrderOnPaymentSucceeded`,
 * which drives `OrderService::confirmOrder()` per order (inventory
 * confirmation, wallet/gift-card/loyalty capture, status history and the
 * `OrderConfirmed` event) — a mass `orders.status = confirmed` update here
 * would bypass all of that. As defence in depth it does mirror
 * `payment_status = paid` onto any child order that still isn't marked
 * paid (a query-builder update on `payment_status`/`paid_at` only, never
 * on `status`).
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

            // Only DRAFT/ISSUED/PARTIALLY_PAID may become PAID. This listener
            // is queued, so it can land *after* the invoice already reached a
            // terminal or adjustment state (cancelled by
            // CancelInvoiceWhenAllOrdersCancelled, or credited by
            // CreditNoteService). Overwriting one of those would resurrect a
            // cancelled invoice as `paid` while its orders stay cancelled —
            // the order/invoice divergence REQ-079-007 forbids. `status` is
            // cast to InvoiceStatus, so compare the backing value.
            if (! in_array($invoice->status->value, InvoiceStatus::payableValues(), true)) {
                Log::info('MarkInvoicePaidOnPaymentSucceeded: invoice is no longer payable, leaving status untouched.', [
                    'invoice_id' => $invoice->id,
                    'payment_id' => $event->payment->id,
                    'current_status' => $invoice->status->value,
                ]);

                $this->reconcileCoupon($invoice);

                return;
            }

            $invoice->forceFill([
                'status' => InvoiceStatus::PAID,
                'paid_at' => $invoice->paid_at ?? $now,
            ])->save();

            // Defence in depth: only the payment flag, never `status` —
            // the order state machine belongs to OrderService::confirmOrder().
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

            // Redemption uses the benefiting children's payment evidence.
            $this->reconcileCoupon($invoice);
        });
    }

    private function reconcileCoupon(Invoice $invoice): void
    {
        if (app()->bound(CouponRedemptionServiceInterface::class)) {
            app(CouponRedemptionServiceInterface::class)->reconcileForInvoice((int) $invoice->tenant_id, (int) $invoice->id);
        }
    }
}
