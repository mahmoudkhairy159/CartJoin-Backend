<?php

declare(strict_types=1);

namespace Modules\PriceList\App\Http\Controllers\Admin;

use Exception;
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
        // `userGroup` feeds the readable user-group name on list rows
        // (display-only, whenLoaded on the shared resource); `name` is a
        // plain column on user_groups, so the whole-relation load is safe.
        return ['tenant', 'currency', 'userGroup'];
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

    /**
     * Enriched show: the priced lines carry a readable variant label instead
     * of a bare `variant_id`.
     */
    public function show(int $id): JsonResponse
    {
        try {
            $priceList = $this->priceListService->findWithVariantLabels(
                $id,
                $this->showWith(),
                $this->showSelected(),
                $this->showWithCount(),
            );

            return $this->successResponse(new PriceListResource($priceList));
        } catch (Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
