<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Invoice\App\Console\QueueInvoiceSequenceAudit;
use Modules\Invoice\App\Contracts\CheckoutOrderRepositoryInterface;
use Modules\Invoice\App\Contracts\CheckoutServiceInterface;
use Modules\Invoice\App\Contracts\CheckoutSessionInterface;
use Modules\Invoice\App\Contracts\CheckoutSessionRepositoryInterface;
use Modules\Invoice\App\Contracts\CreditNoteRepositoryInterface;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceNumberGeneratorInterface;
use Modules\Invoice\App\Contracts\InvoiceNumberingPolicyRepositoryInterface;
use Modules\Invoice\App\Contracts\InvoiceRepositoryInterface;
use Modules\Invoice\App\Contracts\InvoiceSequenceAuditInterface;
use Modules\Invoice\App\Contracts\InvoiceSequenceAuditRepositoryInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Contracts\OrderDraftRepositoryInterface;
use Modules\Invoice\App\Contracts\OrderDraftServiceInterface;
use Modules\Invoice\App\Jobs\EnsureCreditNotesForSettledRefundsJob;
use Modules\Invoice\App\Jobs\QueueDueOrderDraftReminders;
use Modules\Invoice\App\Jobs\RefreshInvoiceSequenceAuditJob;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\App\Models\CreditNoteItem;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\App\Models\InvoiceItem;
use Modules\Invoice\App\Observers\CreditNoteItemObserver;
use Modules\Invoice\App\Observers\CreditNoteObserver;
use Modules\Invoice\App\Observers\InvoiceItemObserver;
use Modules\Invoice\App\Observers\InvoiceObserver;
use Modules\Invoice\App\Repositories\CheckoutOrderRepository;
use Modules\Invoice\App\Repositories\CheckoutSessionRepository;
use Modules\Invoice\App\Repositories\CreditNoteRepository;
use Modules\Invoice\App\Repositories\InvoiceNumberingPolicyRepository;
use Modules\Invoice\App\Repositories\InvoiceRepository;
use Modules\Invoice\App\Repositories\InvoiceSequenceAuditRepository;
use Modules\Invoice\App\Repositories\OrderDraftRepository;
use Modules\Invoice\App\Services\CheckoutService;
use Modules\Invoice\App\Services\CheckoutSessionService;
use Modules\Invoice\App\Services\CreditNoteService;
use Modules\Invoice\App\Services\InvoiceNumberGenerator;
use Modules\Invoice\App\Services\InvoiceSequenceAudit;
use Modules\Invoice\App\Services\InvoiceService;
use Modules\Invoice\App\Services\OrderDraftService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class InvoiceServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Invoice';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'invoice';

    /**
     * Provider classes to register.
     *
     * @var string[]
     */
    protected array $providers = [
        EventServiceProvider::class,
        RouteServiceProvider::class,
    ];

    /**
     * Register module services.
     *
     * 079-multi-vendor-checkout: the former InvoiceLookupInterface (a lazy,
     * read-only cross-module contract for Order to display invoice status)
     * is removed — orders.invoice_id is now a real FK, so Order reads the
     * relation directly instead.
     */
    public function register(): void
    {
        parent::register();
        $this->registerServices();
    }

    public function boot(): void
    {
        parent::boot();
        $this->commands([QueueInvoiceSequenceAudit::class]);

        // BE-2 item 5: immutability guards on the four financial documents.
        // A numbered invoice (and its items) is a frozen legal document;
        // credit notes and their items are immutable after creation.
        Invoice::observe(InvoiceObserver::class);
        InvoiceItem::observe(InvoiceItemObserver::class);
        CreditNote::observe(CreditNoteObserver::class);
        CreditNoteItem::observe(CreditNoteItemObserver::class);

        $this->app->afterResolving(Schedule::class, static function (Schedule $schedule): void {
            $schedule->job(new FanOutTenantsJob(RefreshInvoiceSequenceAuditJob::class), 'maintenance')
                ->name('invoice:sequence-audits')->dailyAt('02:30')->timezone('UTC')->withoutOverlapping()->onOneServer();
            $schedule->job(new QueueDueOrderDraftReminders, 'maintenance')
                ->name('invoice:draft-reminders')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
            // BE-2 item 4: every settled refund gets a credit note — swept
            // every 15 minutes, fanned out per tenant (same pattern as
            // bootstrap/app.php's payment/refund sweepers).
            $schedule->job(new FanOutTenantsJob(EnsureCreditNotesForSettledRefundsJob::class), 'maintenance')
                ->name('invoice:credit-note-sweeper')->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
        });
    }

    protected function registerServices(): void
    {
        $this->app->bind(OrderDraftRepositoryInterface::class, OrderDraftRepository::class);
        $this->app->bind(InvoiceNumberingPolicyRepositoryInterface::class, InvoiceNumberingPolicyRepository::class);
        $this->app->bind(InvoiceSequenceAuditRepositoryInterface::class, InvoiceSequenceAuditRepository::class);
        $this->app->bind(CheckoutOrderRepositoryInterface::class, CheckoutOrderRepository::class);
        $this->app->bind(InvoiceNumberGeneratorInterface::class, InvoiceNumberGenerator::class);
        $this->app->bind(InvoiceSequenceAuditInterface::class, InvoiceSequenceAudit::class);
        $this->app->bind(InvoiceServiceInterface::class, InvoiceService::class);
        $this->app->bind(InvoiceRepositoryInterface::class, InvoiceRepository::class);
        $this->app->bind(CreditNoteServiceInterface::class, CreditNoteService::class);
        $this->app->bind(CreditNoteRepositoryInterface::class, CreditNoteRepository::class);
        $this->app->bind(CheckoutSessionInterface::class, CheckoutSessionService::class);
        $this->app->bind(CheckoutSessionRepositoryInterface::class, CheckoutSessionRepository::class);
        $this->app->bind(CheckoutServiceInterface::class, CheckoutService::class);
        $this->app->bind(OrderDraftServiceInterface::class, OrderDraftService::class);

        // PaymentInitiatorInterface is NOT bound here — this module only
        // *defines* the port (checkout is its consumer); 051-payment binds
        // PaymentService to it in its own ServiceProvider.
    }

    /**
     * Delegates to the parent for normal module config, then merges
     * invoice-owned ACL definitions into the global acl/tenant-acl/vendor-acl
     * keys (admin, tenant, and vendor surfaces respectively).
     */
    protected function registerConfig(): void
    {
        parent::registerConfig();

        $this->mergeConfigFrom(
            module_path($this->name, 'config/acl.php'),
            'acl'
        );

        $this->mergeConfigFrom(
            module_path($this->name, 'config/tenant_acl.php'),
            'tenant-acl'
        );

        $this->mergeConfigFrom(
            module_path($this->name, 'config/vendor_acl.php'),
            'vendor-acl'
        );
    }
}
