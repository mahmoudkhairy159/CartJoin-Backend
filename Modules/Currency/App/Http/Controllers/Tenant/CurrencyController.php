<?php

declare(strict_types=1);

namespace Modules\Currency\App\Http\Controllers\Tenant;

use App\Support\ApiPagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\BaseModule\App\Http\Requests\Tenant\TenantResourceIndexRequest;
use Modules\Currency\App\Contracts\CurrencyServiceInterface;
use Modules\Currency\App\resources\Admin\Currency\CurrencyDropdownCollection;
use Modules\Currency\App\resources\Tenant\Currency\CurrencyCollection;
use Modules\Currency\App\resources\Tenant\Currency\CurrencyResource;

/**
 * Tenant-admin (tenant-api guard) read-only access to the global currency
 * catalog.
 *
 * Tenant admins browse active currencies to pick their store's currency via
 * tenant_settings.currency_id. Currency is global reference data — there is no
 * tenant_id to scope by, and tenants never mutate these rows.
 */
class CurrencyController extends BaseController
{
    protected string $guard;

    public function __construct(
        protected CurrencyServiceInterface $currencyService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:currencies.show'])->only(['index', 'show', 'listDropdown']);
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

    /**
     * @return list<string>
     */
    protected function indexSortableColumns(): array
    {
        return [
            ...parent::indexSortableColumns(),
            'code',
            'is_active',
        ];
    }

    public const INDEX_FILTERS = ['search', 'code'];

    protected function indexFilters(Request $request): array
    {
        // Tenants only ever see active currencies.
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
        return __('currency::app.tenant.currencies.not-found');
    }

    public function index(TenantResourceIndexRequest $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function listDropdown(TenantResourceIndexRequest $request): JsonResponse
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
