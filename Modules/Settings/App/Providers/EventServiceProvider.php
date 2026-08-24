<?php

declare(strict_types=1);

namespace Modules\Settings\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * Tenant settings provisioning runs in Modules/Tenant's TenantObserver::created()
     * (REQ-032-003). Settings no longer registers a duplicate eloquent listener.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [];

    protected static $shouldDiscoverEvents = false;

    protected function configureEmailVerification(): void {}
}
