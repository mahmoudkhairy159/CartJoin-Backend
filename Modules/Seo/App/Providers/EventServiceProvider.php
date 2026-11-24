<?php

declare(strict_types=1);

namespace Modules\Seo\App\Providers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;
use Modules\Brand\App\Models\Brand;
use Modules\Category\App\Models\Category;
use Modules\Inventory\App\Models\InventoryBalance;
use Modules\Product\App\Events\ProductSlugsChanged;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductVariant;
use Modules\Seo\App\Jobs\GenerateSitemapJob;
use Modules\Seo\App\Listeners\RegenerateTenantSitemap;
use Modules\Seo\App\Support\ProductIndexability;
use Modules\Tenant\App\Events\TenantCanonicalDomainChanged;
use Modules\Vendor\App\Models\TenantVendor;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        TenantCanonicalDomainChanged::class => [RegenerateTenantSitemap::class],
        ProductSlugsChanged::class => [RegenerateTenantSitemap::class],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = true;

    public function boot(): void
    {
        parent::boot();

        foreach ([Product::class, ProductVariant::class, Category::class, Brand::class, TenantVendor::class, InventoryBalance::class] as $model) {
            Event::listen(['eloquent.saved: '.$model, 'eloquent.deleted: '.$model], function (Model $entity): void {
                $tenantId = (int) $entity->getAttribute('tenant_id');
                if ($tenantId > 0 && (! $entity instanceof InventoryBalance || app(ProductIndexability::class)->hidesOutOfStock($tenantId))) {
                    GenerateSitemapJob::dispatch($tenantId)->onQueue('maintenance')->afterCommit();
                }
            });
        }
    }

    /**
     * Configure the proper event listeners for email verification.
     */
    protected function configureEmailVerification(): void {}
}
