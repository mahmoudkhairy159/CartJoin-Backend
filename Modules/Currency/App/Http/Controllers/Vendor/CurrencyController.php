<?php

declare(strict_types=1);

namespace Modules\Currency\App\Http\Controllers\Vendor;

use App\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Vendor\VendorResourceIndexRequest;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\Currency\App\resources\Admin\Currency\CurrencyDropdownCollection;
use Modules\Currency\App\resources\Vendor\Currency\CurrencyCollection;
use Modules\Currency\App\resources\Vendor\Currency\CurrencyResource;

/**
 * Vendor-admin (vendor-api guard) read-only access to the global currency
 * catalog for pricing/FX context. Vendors never mutate currency rows.
 */
class CurrencyController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected CurrencyServiceInterface $currencyService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:vendor.currencies.show'])->only(['index', 'show', 'listDropdown']);
    }

    protected function getService(): CurrencyServiceInterface
    {
        return $this->currencyService;
    }

    protected function resourceClass(): string
    {
        return CurrencyResource::class;
    }

    protected function collectionClass(): string
    {
        return CurrencyCollection::class;
    }

    public const INDEX_FILTERS = ['search', 'code'];

    protected function indexFilters(Request $request): array
    {
        // Vendors only ever see active currencies.
        return array_merge(
            parent::indexFilters($request),
            ['isActive' => 1],
        );
    }

    protected function indexWith(): array
    {
        return ['translations'];
    }

    protected function showWith(): array
    {
        return ['translations'];
    }

    protected function notFoundMessage(): string
    {
        return __('currency::app.vendor.currencies.not-found');
    }

    public function index(VendorResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    /**
     * Mirrors `Tenant\CurrencyController::listDropdown` — vendors only ever
     * see active currencies (REQ-062-004 pricing/FX context).
     */
    public function listDropdown(VendorResourceIndexRequest $request): JsonResponse
    {
        try {
            $data = $this->currencyService->listDropdown(
                filters: ['isActive' => 1, ...$request->safe()->only(['search'])],
                selected: ['id', 'code', 'symbol'],
                perPage: ApiPagination::limit($request->validated('per_page'), 10),
            );

            return $this->successResponse(new CurrencyDropdownCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }
}
