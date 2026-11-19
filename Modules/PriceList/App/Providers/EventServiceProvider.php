<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\PriceList\App\Listeners\DeleteTenantPriceLists;
use Modules\Tenant\App\Events\MerchantScopeDeleting;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        MerchantScopeDeleting::class => [DeleteTenantPriceLists::class],
    ];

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
