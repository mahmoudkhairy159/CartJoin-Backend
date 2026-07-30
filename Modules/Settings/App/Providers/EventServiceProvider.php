<?php

declare(strict_types=1);

namespace Modules\Settings\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Settings\App\Listeners\ProvisionTenantSettings;
use Modules\Tenant\App\Models\Tenant;

class EventServiceProvider extends ServiceProvider
{
    /**
     * REQ-032-003 — a new tenant gets a settings row seeded from platform
     * defaults, with no manual step.
     *
     * Settings listens to Tenant's `created` MODEL event from its own provider
     * rather than adding logic to Modules/Tenant's TenantObserver: the Tenant
     * module must not have to know Settings exists (Constitution Principle II,
     * module-first architecture). Settings owns its own provisioning trigger.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        'eloquent.created: '.Tenant::class => [
            ProvisionTenantSettings::class,
        ],
    ];

    /**
     * Auto-discovery would ALSO register the listener above (it lives in the
     * conventional Listeners directory), producing a double provision. The
     * explicit mapping is the one that documents intent, so discovery is off.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = false;

    protected function configureEmailVerification(): void {}
}
