<?php

namespace Modules\Invoice\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Invoice\App\Listeners\IssueCreditNoteOnRefundSettled;
use Modules\Invoice\App\Listeners\IssueInvoiceOnOrderPaid;
use Modules\Payment\App\Events\PaymentSucceeded;
use Modules\Refund\App\Events\RefundSucceeded;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        PaymentSucceeded::class => [
            IssueInvoiceOnOrderPaid::class,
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
