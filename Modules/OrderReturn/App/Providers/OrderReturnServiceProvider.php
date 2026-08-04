<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Providers;

use Modules\OrderReturn\App\Contracts\ReturnPolicyServiceInterface;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Services\ReturnPolicyService;
use Modules\OrderReturn\App\Services\ReturnService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class OrderReturnServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'OrderReturn';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'orderreturn';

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
     * Both repositories are concrete-only (project convention) — the
     * container resolves them unaided. Only the service interfaces need a
     * binding.
     */
    public function register(): void
    {
        parent::register();
        $this->registerServices();
    }

    protected function registerServices(): void
    {
        $this->app->bind(ReturnPolicyServiceInterface::class, ReturnPolicyService::class);
        $this->app->bind(ReturnServiceInterface::class, ReturnService::class);
    }

    /**
     * Normal module config, plus this module's ACL definitions merged into
     * the global admin/tenant/vendor permission trees.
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
