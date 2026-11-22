<?php

declare(strict_types=1);

namespace Modules\Seo\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Seo\App\Listeners\RegenerateTenantSitemap;
use Modules\Tenant\App\Events\TenantCanonicalDomainChanged;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [TenantCanonicalDomainChanged::class => [RegenerateTenantSitemap::class]];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = true;

    /**
     * Configure the proper event listeners for email verification.
     */
    protected function configureEmailVerification(): void {}
}
