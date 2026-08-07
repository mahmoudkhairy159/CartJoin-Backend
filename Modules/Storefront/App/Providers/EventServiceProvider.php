<?php

declare(strict_types=1);

namespace Modules\Storefront\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Storefront\App\Listeners\FlushStorefrontCacheOnVendorStatusChange;
use Modules\Storefront\App\Listeners\ProvisionDefaultPages;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Events\TenantVendorStatusChanged;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * Explicit (not discovered) so each listener registers exactly once:
     *   - ProvisionDefaultPages seeds the default CMS pages + main menu when a
     *     tenant is created (REQ-073-007), mirroring Settings' pattern.
     *   - FlushStorefrontCacheOnVendorStatusChange purges the affected tenant's
     *     composed-page cache when a vendor is suspended (REQ-073-006).
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        'eloquent.created: '.Tenant::class => [
            ProvisionDefaultPages::class,
        ],
        TenantVendorStatusChanged::class => [
            FlushStorefrontCacheOnVendorStatusChange::class,
        ],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = false;

    /**
     * Configure the proper event listeners for email verification.
     */
    protected function configureEmailVerification(): void {}
}
