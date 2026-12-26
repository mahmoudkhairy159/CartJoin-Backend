<?php

declare(strict_types=1);

namespace Modules\Product\App\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\Product\App\Console\ObserveMerchantOfferEligibility;
use Modules\Product\App\Contracts\AttributeGroupServiceInterface;
use Modules\Product\App\Contracts\AttributeServiceInterface;
use Modules\Product\App\Contracts\AttributeValueRepositoryInterface;
use Modules\Product\App\Contracts\AttributeValueServiceInterface;
use Modules\Product\App\Contracts\MerchantLifecycleOfferReadInterface;
use Modules\Product\App\Contracts\MerchantOfferEvidenceInterface;
use Modules\Product\App\Contracts\MerchantOfferEvidenceRepositoryInterface;
use Modules\Product\App\Contracts\ProductImageRepositoryInterface;
use Modules\Product\App\Contracts\ProductImportRepositoryInterface;
use Modules\Product\App\Contracts\ProductImportServiceInterface;
use Modules\Product\App\Contracts\ProductMediaServiceInterface;
use Modules\Product\App\Contracts\ProductRepositoryInterface;
use Modules\Product\App\Contracts\ProductReviewRepositoryInterface;
use Modules\Product\App\Contracts\ProductReviewServiceInterface;
use Modules\Product\App\Contracts\ProductServiceInterface;
use Modules\Product\App\Contracts\ProductVariantRepositoryInterface;
use Modules\Product\App\Contracts\ProductVariantServiceInterface;
use Modules\Product\App\Contracts\SellableVariantReadInterface;
use Modules\Product\App\Contracts\VendorPublicationRequirementsInterface;
use Modules\Product\App\Models\Product;
use Modules\Product\App\Models\ProductImage;
use Modules\Product\App\Models\ProductVariant;
use Modules\Product\App\Observers\MerchantOfferVariantObserver;
use Modules\Product\App\Observers\ProductImageVariantsObserver;
use Modules\Product\App\Observers\ProductObserver;
use Modules\Product\App\Repositories\AttributeGroupRepository;
use Modules\Product\App\Repositories\AttributeRepository;
use Modules\Product\App\Repositories\AttributeValueRepository;
use Modules\Product\App\Repositories\MerchantOfferEvidenceRepository;
use Modules\Product\App\Repositories\ProductImageRepository;
use Modules\Product\App\Repositories\ProductImportRepository;
use Modules\Product\App\Repositories\ProductRepository;
use Modules\Product\App\Repositories\ProductReviewRepository;
use Modules\Product\App\Repositories\ProductVariantRepository;
use Modules\Product\App\Repositories\SellableVariantReadRepository;
use Modules\Product\App\Services\AttributeGroupService;
use Modules\Product\App\Services\AttributeService;
use Modules\Product\App\Services\AttributeValueService;
use Modules\Product\App\Services\MerchantOfferEvidenceService;
use Modules\Product\App\Services\NoAdditionalVendorPublicationRequirements;
use Modules\Product\App\Services\ProductImportService;
use Modules\Product\App\Services\ProductMediaService;
use Modules\Product\App\Services\ProductReviewService;
use Modules\Product\App\Services\ProductService;
use Modules\Product\App\Services\ProductVariantService;
use Nwidart\Modules\Support\ModuleServiceProvider;

class ProductServiceProvider extends ModuleServiceProvider
{
    /**
     * The name of the module.
     */
    protected string $name = 'Product';

    /**
     * The lowercase version of the module name.
     */
    protected string $nameLower = 'product';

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
     * Register the service provider.
     */
    public function register(): void
    {
        parent::register();

        $this->app->bind(SellableVariantReadInterface::class, SellableVariantReadRepository::class);
        $this->registerServices();
    }

    /**
     * Boot module-level features: register the Product observer.
     */
    public function boot(): void
    {
        parent::boot();

        Product::observe(ProductObserver::class);
        Product::observe(ProductImageVariantsObserver::class);
        ProductImage::observe(ProductImageVariantsObserver::class);
        ProductVariant::observe(MerchantOfferVariantObserver::class);
        $this->commands([ObserveMerchantOfferEligibility::class]);
        $this->callAfterResolving(Schedule::class, function ($schedule): void {
            $schedule->command('products:observe-merchant-offers')->hourly()->withoutOverlapping();
        });
    }

    /**
     * Bind service contracts to their concrete implementations.
     */
    protected function registerServices(): void
    {
        $this->app->bind(AttributeValueRepositoryInterface::class, AttributeValueRepository::class);
        $this->app->bind(ProductImageRepositoryInterface::class, ProductImageRepository::class);
        $this->app->bind(ProductVariantRepositoryInterface::class, ProductVariantRepository::class);
        $this->app->when(AttributeService::class)->needs(CrudRepositoryInterface::class)->give(AttributeRepository::class);
        $this->app->when(AttributeGroupService::class)->needs(CrudRepositoryInterface::class)->give(AttributeGroupRepository::class);
        $this->app->bind(ProductRepositoryInterface::class, ProductRepository::class);
        $this->app->bind(MerchantOfferEvidenceRepositoryInterface::class, MerchantOfferEvidenceRepository::class);
        $this->app->bind(MerchantOfferEvidenceInterface::class, MerchantOfferEvidenceService::class);
        $this->app->bind(MerchantLifecycleOfferReadInterface::class, MerchantOfferEvidenceService::class);
        $this->app->bindIf(VendorPublicationRequirementsInterface::class, NoAdditionalVendorPublicationRequirements::class);
        $this->app->bind(ProductImportRepositoryInterface::class, ProductImportRepository::class);
        $this->app->bind(ProductImportServiceInterface::class, ProductImportService::class);
        $this->app->bind(ProductReviewRepositoryInterface::class, ProductReviewRepository::class);
        $this->app->scoped(ProductReviewServiceInterface::class, ProductReviewService::class);
        $this->app->bind(ProductServiceInterface::class, ProductService::class);
        $this->app->bind(ProductVariantServiceInterface::class, ProductVariantService::class);
        $this->app->bind(ProductMediaServiceInterface::class, ProductMediaService::class);
        $this->app->bind(AttributeServiceInterface::class, AttributeService::class);
        $this->app->bind(AttributeGroupServiceInterface::class, AttributeGroupService::class);
        $this->app->bind(AttributeValueServiceInterface::class, AttributeValueService::class);
    }

    /**
     * Register config. Delegates to the parent for normal module config,
     * then merges ACL definitions into the global acl/tenant-acl/vendor-acl keys.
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
