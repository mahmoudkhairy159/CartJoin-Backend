<?php

declare(strict_types=1);

namespace Modules\RecommendationEngine\App\Providers;

use Modules\Product\App\Events\ProductPublished;
use Modules\Product\App\Events\ProductUnpublished;
use Modules\RecommendationEngine\App\Listeners\FlushRecommendationsOnCatalogChange;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        // A catalog change invalidates every cached rail for that tenant.
        ProductPublished::class => [FlushRecommendationsOnCatalogChange::class],
        ProductUnpublished::class => [FlushRecommendationsOnCatalogChange::class],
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
