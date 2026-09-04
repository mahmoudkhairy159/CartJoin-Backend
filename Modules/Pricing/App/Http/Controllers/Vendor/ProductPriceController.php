<?php

declare(strict_types=1);

namespace Modules\Pricing\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Pricing\App\Contracts\ProductPriceServiceInterface;
use Modules\Pricing\App\Http\Requests\Vendor\ProductPrice\StoreProductPriceRequest;
use Modules\Pricing\App\Http\Requests\Vendor\ProductPrice\UpdateProductPriceRequest;
use Modules\Pricing\App\resources\Vendor\ProductPrice\ProductPriceCollection;
use Modules\Pricing\App\resources\Vendor\ProductPrice\ProductPriceResource;

class ProductPriceController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected ProductPriceServiceInterface $productPriceService,
    ) {
        $this->guard = 'vendor-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:pricing.product-prices.show'])->only(['index', 'show']);
        $this->middleware(['vendorPermission:pricing.product-prices.create'])->only(['store']);
        $this->middleware(['vendorPermission:pricing.product-prices.update'])->only(['update']);
        $this->middleware(['vendorPermission:pricing.product-prices.destroy'])->only(['destroy']);
    }

    protected function getService(): ProductPriceServiceInterface
    {
        return $this->productPriceService;
    }

    protected function resourceClass(): string
    {
        return ProductPriceResource::class;
    }

    protected function collectionClass(): string
    {
        return ProductPriceCollection::class;
    }

    /**
     * Lazily resolve the active tenant workspace from the middleware-merged
     * request value.
     *
     * The shared ResolveVendorTenantMiddleware (from Modules/Vendor, mounted on
     * the whole api/vendor group in RouteServiceProvider) reads X-Tenant-ID,
     * validates an `approved` tenant_vendors row for the authenticated vendor,
     * and merges the resolved tenant_id into the request.
     *
     * Read it here, never in the constructor — Laravel instantiates the
     * controller once to gather constructor-bound middleware, *before* the
     * route middleware pipeline runs, so a constructor-captured value is always
     * null. (See the 030-vendor-audit post-merge review for the identical bug.)
     *
     * Before 036 this came from `request()->user()?->tenant_id`, an attribute
     * VendorAdmin does not have — every vendor query resolved a null tenant.
     */
    protected function tenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }

    /**
     * vendor_id always comes from the authenticated vendor admin's JWT claim,
     * never from the request body or header.
     */
    protected function vendorId(): ?int
    {
        return (int) Auth::guard($this->guard)->user()?->vendor_id ?: null;
    }

    /**
     * Vendor surface: dual-scoped to vendor_id AND tenant_id
     * (constitution Principle IV).
     */
    protected function indexFilters(Request $request): array
    {
        return array_merge(
            $request->only(['search', 'variantId', 'type', 'minQty', 'active', 'priceRange', 'dateRange']),
            ['tenantId' => $this->tenantId(), 'vendorId' => $this->vendorId()],
        );
    }

    protected function indexWith(): array
    {
        return ['variant'];
    }

    protected function showWith(): array
    {
        return ['variant'];
    }

    protected function createdMessage(): string
    {
        return __('pricing::app.product-price.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('pricing::app.product-price.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('pricing::app.product-price.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('pricing::app.product-price.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        if ($this->tenantId() === null) {
            return $this->errorResponse([], $this->notFoundMessage(), 404);
        }

        return $this->handleIndex($request);
    }

    public function store(StoreProductPriceRequest $request): JsonResponse
    {
        if ($this->tenantId() === null) {
            return $this->errorResponse([], $this->notFoundMessage(), 404);
        }

        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        if ($this->tenantId() === null) {
            return $this->errorResponse([], $this->notFoundMessage(), 404);
        }

        $this->requireVendorOwnership($id);

        return $this->handleShow($id);
    }

    public function update(UpdateProductPriceRequest $request, int $id): JsonResponse
    {
        if ($this->tenantId() === null) {
            return $this->errorResponse([], $this->notFoundMessage(), 404);
        }

        $this->requireVendorOwnership($id);

        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        if ($this->tenantId() === null) {
            return $this->errorResponse([], $this->notFoundMessage(), 404);
        }

        $this->requireVendorOwnership($id);

        return $this->handleDestroy($id);
    }

    /**
     * Verify the row belongs to this vendor AND current tenant workspace.
     * Wrong-tenant or wrong-vendor → 404 (never 403).
     *
     * Defense in depth: the middleware has already 404'd an unresolvable
     * workspace, and each action re-checks tenantId() before reaching here.
     */
    protected function requireVendorOwnership(int $id): void
    {
        $row = $this->productPriceService
            ->scopeForCurrentGuard()
            ->where('id', $id)
            ->first();

        if (! $row) {
            abort(404, __('pricing::app.product-price.not-found'));
        }
    }
}
