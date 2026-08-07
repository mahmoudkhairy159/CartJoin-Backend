<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\PriceList\App\Contracts\PriceListServiceInterface;
use Modules\PriceList\App\resources\Tenant\PriceList\PriceListCollection;
use Modules\PriceList\App\resources\Tenant\PriceList\PriceListResource;

/**
 * Admin (platform) surface for price lists — read-only cross-tenant oversight.
 * The Tenant surface (Modules\PriceList\App\Http\Controllers\Tenant) owns all
 * create/update/delete; the platform admin only inspects.
 */
class PriceListController extends BaseController
{
    public function __construct(
        protected PriceListServiceInterface $priceListService
    ) {
        Auth::setDefaultDriver('admin-api');

        $this->middleware('auth:admin-api');
        $this->middleware('permission:price_lists.show')->only(['index', 'show']);
    }

    protected function getService(): PriceListServiceInterface
    {
        return $this->priceListService;
    }

    protected function resourceClass(): string
    {
        return PriceListResource::class;
    }

    protected function collectionClass(): string
    {
        return PriceListCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'tenantId', 'userGroupId', 'currencyId', 'isActive', 'dateRange']);
    }

    protected function indexWith(): array
    {
        return ['tenant', 'currency'];
    }

    protected function indexWithCount(): array
    {
        return ['items'];
    }

    protected function showWith(): array
    {
        return ['tenant', 'currency', 'items'];
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }
}
