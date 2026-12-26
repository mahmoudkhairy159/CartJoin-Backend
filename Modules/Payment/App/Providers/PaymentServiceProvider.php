<?php

declare(strict_types=1);

namespace Modules\Payment\App\Providers;

use App\Jobs\Tenancy\FanOutTenantsJob;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Invoice\App\Contracts\PaymentInitiatorInterface;
use Modules\Order\App\Contracts\FulfillmentPaymentPolicyInterface;
use Modules\Order\App\Models\Order;
use Modules\Payment\App\Contracts\CheckoutDocumentRepositoryInterface;
use Modules\Payment\App\Contracts\CheckoutPaymentOperationRepositoryInterface;
use Modules\Payment\App\Contracts\CohortFundingEvidenceInterface;
use Modules\Payment\App\Contracts\CohortFundingReadInterface;
use Modules\Payment\App\Contracts\CohortFundingRepositoryInterface;
use Modules\Payment\App\Contracts\MerchantFundingEvidenceInterface;
use Modules\Payment\App\Contracts\MerchantFundingReadInterface;
use Modules\Payment\App\Contracts\MerchantFundingRepositoryInterface;
use Modules\Payment\App\Contracts\OrderOperationsPaymentEvidenceInterface;
use Modules\Payment\App\Contracts\OrderOperationsPaymentProvenanceReadInterface;
use Modules\Payment\App\Contracts\OrderOperationsPaymentRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentAttemptRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentDeclineRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentEventRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentGatewayRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentGatewayServiceInterface;
use Modules\Payment\App\Contracts\PaymentIntentRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentOperationInterface;
use Modules\Payment\App\Contracts\PaymentRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Contracts\ReconciliationDeskRepositoryInterface;
use Modules\Payment\App\Contracts\TestPaymentServiceInterface;
use Modules\Payment\App\Gateways\BankTransferGateway;
use Modules\Payment\App\Gateways\CodGateway;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Gateways\SystemCreditGateway;
use Modules\Payment\App\Gateways\TestPaymobGateway;
use Modules\Payment\App\Jobs\ExpireStalePaymentsJob;
use Modules\Payment\App\Jobs\ReconcilePaymentWork;
use Modules\Payment\App\Jobs\ResumeCheckoutPayments;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Models\PaymentIntent;
use Modules\Payment\App\Observers\CohortOrderFundingObserver;
use Modules\Payment\App\Observers\CohortPaymentIntentObserver;
use Modules\Payment\App\Observers\CohortPaymentObserver;
use Modules\Payment\App\Observers\OrderOperationsPaymentIntentObserver;
use Modules\Payment\App\Observers\OrderOperationsPaymentObserver;
use Modules\Payment\App\Reconciliation\CaseRepository;
use Modules\Payment\App\Reconciliation\PaymobProviderReconciliationEvidence;
use Modules\Payment\App\Reconciliation\ProviderReconciliationEvidenceInterface;
use Modules\Payment\App\Reconciliation\ReconciliationDesk;
use Modules\Payment\App\Reconciliation\ReconciliationDeskInterface;
use Modules\Payment\App\Repositories\CheckoutDocumentRepository;
use Modules\Payment\App\Repositories\CheckoutPaymentOperationRepository;
use Modules\Payment\App\Repositories\CohortFundingRepository;
use Modules\Payment\App\Repositories\MerchantFundingRepository;
use Modules\Payment\App\Repositories\OrderOperationsPaymentRepository;
use Modules\Payment\App\Repositories\PaymentAttemptRepository;
use Modules\Payment\App\Repositories\PaymentEventRepository;
use Modules\Payment\App\Repositories\PaymentGatewayRepository;
use Modules\Payment\App\Repositories\PaymentIntentRepository;
use Modules\Payment\App\Repositories\PaymentRepository;
use Modules\Payment\App\Services\CohortFundingEvidenceService;
use Modules\Payment\App\Services\CohortFundingReadService;
use Modules\Payment\App\Services\FulfillmentPaymentPolicy;
use Modules\Payment\App\Services\MerchantFundingService;
use Modules\Payment\App\Services\OrderOperationsPaymentProvenanceService;
use Modules\Payment\App\Services\PaymentGatewayService;
use Modules\Payment\App\Services\PaymentService;
use Modules\Payment\App\Services\TestPaymentService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PaymentServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();
        Payment::observe(CohortPaymentObserver::class);
        Payment::observe(OrderOperationsPaymentObserver::class);
        PaymentIntent::observe(CohortPaymentIntentObserver::class);
        PaymentIntent::observe(OrderOperationsPaymentIntentObserver::class);
        Order::observe(CohortOrderFundingObserver::class);
        $this->app->booted(fn () => $this->app->make(Schedule::class)
            ->job(new FanOutTenantsJob(ResumeCheckoutPayments::class))
            ->name('payment-checkout-outbox')->everyMinute()->withoutOverlapping(5)->onOneServer());
        $this->app->booted(fn () => $this->app->make(Schedule::class)
            ->job(new FanOutTenantsJob(ReconcilePaymentWork::class))
            ->name('payment-reconciliation-work')->everyFiveMinutes()->withoutOverlapping(5)->onOneServer());
        // BE-3: expire stale hosted attempts. The per-tenant child runs the
        // gateway inquiry first, so a payment whose webhook was lost is
        // finalized from provider truth instead of being declared expired.
        $this->app->booted(fn () => $this->app->make(Schedule::class)
            ->job(new FanOutTenantsJob(ExpireStalePaymentsJob::class))
            ->name('payment-expire-stale')->everyFiveMinutes()->withoutOverlapping(5)->onOneServer());
    }

    /**
     * The name of the module.
     */
    protected string $name = 'Payment';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'payment';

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
     * Binds all interfaces to their concrete implementations.
     * Per-driver gateway bindings use the "payment-gateway.{code}" convention
     * so the service layer resolves them dynamically by provider enum value.
     */
    public function register(): void
    {
        $this->app->bind(FulfillmentPaymentPolicyInterface::class,
            FulfillmentPaymentPolicy::class);
        parent::register();
        $this->registerServices();
    }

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
    }

    protected function registerServices(): void
    {
        $this->app->bind(ReconciliationDeskInterface::class,
            ReconciliationDesk::class);
        // BE-3: the real Paymob inquiry replaces the always-null stub, so
        // hosted-attempt cases can be adjudicated from provider truth.
        $this->app->bind(ProviderReconciliationEvidenceInterface::class,
            PaymobProviderReconciliationEvidence::class);
        $this->app->bind(OrderOperationsPaymentRepositoryInterface::class,
            OrderOperationsPaymentRepository::class);
        $this->app->bind(OrderOperationsPaymentEvidenceInterface::class,
            OrderOperationsPaymentProvenanceService::class);
        $this->app->bind(OrderOperationsPaymentProvenanceReadInterface::class,
            OrderOperationsPaymentProvenanceService::class);
        $this->app->bind(MerchantFundingRepositoryInterface::class, MerchantFundingRepository::class);
        $this->app->bind(MerchantFundingEvidenceInterface::class, MerchantFundingService::class);
        $this->app->bind(MerchantFundingReadInterface::class, MerchantFundingService::class);
        $this->app->bind(CohortFundingReadInterface::class, CohortFundingReadService::class);
        $this->app->bind(CohortFundingEvidenceInterface::class, CohortFundingEvidenceService::class);
        $this->app->bind(PaymentAttemptRepositoryInterface::class, PaymentAttemptRepository::class);
        $this->app->bind(CheckoutDocumentRepositoryInterface::class, CheckoutDocumentRepository::class);
        $this->app->bind(PaymentDeclineRepositoryInterface::class, CaseRepository::class);
        $this->app->bind(ReconciliationDeskRepositoryInterface::class, CaseRepository::class);
        $this->app->bind(CheckoutPaymentOperationRepositoryInterface::class, CheckoutPaymentOperationRepository::class);
        $this->app->bind(CohortFundingRepositoryInterface::class, CohortFundingRepository::class);
        $this->app->bind(PaymentRepositoryInterface::class, PaymentRepository::class);
        $this->app->bind(PaymentIntentRepositoryInterface::class, PaymentIntentRepository::class);
        $this->app->bind(PaymentEventRepositoryInterface::class, PaymentEventRepository::class);
        $this->app->bind(PaymentGatewayRepositoryInterface::class, PaymentGatewayRepository::class);
        // Service interfaces
        $this->app->bind(PaymentServiceInterface::class, PaymentService::class);
        $this->app->bind(PaymentOperationInterface::class, PaymentService::class);
        $this->app->bind(PaymentGatewayServiceInterface::class, PaymentGatewayService::class);

        // Cross-module binding: Order's CheckoutService resolves this.
        $this->app->bind(PaymentInitiatorInterface::class, PaymentService::class);

        // Per-driver gateway bindings (resolved by "payment-gateway.{code}")
        $this->app->bind('payment-gateway.cod', CodGateway::class);
        $this->app->bind('payment-gateway.bank_transfer', BankTransferGateway::class);
        $this->app->bind('payment-gateway.paymob', fn ($app) => $app->make(TestPaymobGateway::enabled() ? TestPaymobGateway::class : PaymobGateway::class));
        $this->app->bind(TestPaymentServiceInterface::class, TestPaymentService::class);
        $this->app->bind('payment-gateway.system_credit', SystemCreditGateway::class);
    }
}
