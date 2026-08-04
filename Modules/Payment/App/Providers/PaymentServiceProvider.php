<?php

declare(strict_types=1);

namespace Modules\Payment\App\Providers;

use Modules\Order\App\Contracts\PaymentInitiatorInterface;
use Modules\Payment\App\Contracts\PaymentEventRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentGatewayRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentGatewayServiceInterface;
use Modules\Payment\App\Contracts\PaymentIntentRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentRepositoryInterface;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Gateways\BankTransferGateway;
use Modules\Payment\App\Gateways\CodGateway;
use Modules\Payment\App\Gateways\PaymobGateway;
use Modules\Payment\App\Gateways\SystemCreditGateway;
use Modules\Payment\App\Repositories\PaymentEventRepository;
use Modules\Payment\App\Repositories\PaymentGatewayRepository;
use Modules\Payment\App\Repositories\PaymentIntentRepository;
use Modules\Payment\App\Repositories\PaymentRepository;
use Modules\Payment\App\Services\PaymentGatewayService;
use Modules\Payment\App\Services\PaymentService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class PaymentServiceProvider extends ModuleServiceProvider
{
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
        // Repository interfaces
        $this->app->bind(PaymentRepositoryInterface::class, PaymentRepository::class);
        $this->app->bind(PaymentGatewayRepositoryInterface::class, PaymentGatewayRepository::class);
        $this->app->bind(PaymentIntentRepositoryInterface::class, PaymentIntentRepository::class);
        $this->app->bind(PaymentEventRepositoryInterface::class, PaymentEventRepository::class);

        // Service interfaces
        $this->app->bind(PaymentServiceInterface::class, PaymentService::class);
        $this->app->bind(PaymentGatewayServiceInterface::class, PaymentGatewayService::class);

        // Cross-module binding: Order's CheckoutService resolves this.
        $this->app->bind(PaymentInitiatorInterface::class, PaymentService::class);

        // Per-driver gateway bindings (resolved by "payment-gateway.{code}")
        $this->app->bind('payment-gateway.cod', CodGateway::class);
        $this->app->bind('payment-gateway.bank_transfer', BankTransferGateway::class);
        $this->app->bind('payment-gateway.paymob', PaymobGateway::class);
        $this->app->bind('payment-gateway.system_credit', SystemCreditGateway::class);
    }
}
