<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Invoice\App\Listeners\CancelInvoiceWhenAllOrdersCancelled;
use Modules\Invoice\App\Listeners\FinalizeInvoiceOnOrderConfirmed;
use Modules\Invoice\App\Listeners\IssueCreditNoteOnRefundSettled;
use Modules\Invoice\App\Listeners\MarkInvoicePaidOnPaymentSucceeded;
use Modules\Order\App\Events\OrderCancelled;
use Modules\Order\App\Events\OrderConfirmed;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Refund\App\Events\RefundSucceeded;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * 079-multi-vendor-checkout: `IssueInvoiceOnOrderPaid` (078) is
     * removed — issuance moved to checkout time
     * (`InvoiceService::issueForOrders()`, called directly from
     * `CheckoutService`). `MarkInvoicePaidOnPaymentSucceeded` replaces it
     * for the payment-capture reaction (invoice → paid; child orders are
     * confirmed by Payment's own listener through OrderService).
     * `CancelInvoiceWhenAllOrdersCancelled` closes the failure side: once
     * every child order of an unpaid invoice is cancelled, the invoice is
     * cancelled too.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        PaymentSucceeded::class => [
            MarkInvoicePaidOnPaymentSucceeded::class,
        ],
        OrderCancelled::class => [
            CancelInvoiceWhenAllOrdersCancelled::class,
        ],
        // BE-2 item 1, settlement path #4: a COD / manually-confirmed order
        // reaches `confirmed` without a payment approval — finalise the
        // numberless DRAFT there too.
        OrderConfirmed::class => [
            FinalizeInvoiceOnOrderConfirmed::class,
        ],
        RefundSucceeded::class => [
            IssueCreditNoteOnRefundSettled::class,
        ],
    ];

    /**
     * Laravel's automatic event discovery only applies when the running
     * class IS the framework's base EventServiceProvider — subclasses like
     * this one are never auto-discovered regardless of this flag. Listeners
     * MUST be registered explicitly above (mirrors Payment's own
     * EventServiceProvider, BUG-001).
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = false;
}
