<?php

declare(strict_types=1);

namespace Modules\Search\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Search\App\Contracts\SearchServiceInterface;
use Modules\Search\App\resources\Tenant\SearchQueryLog\SearchQueryLogCollection;

/**
 * Tenant Admin search query log controller (REQ-037-005).
 *
 * A Tenant Admin can view their own tenant's search query log only.
 * Cross-tenant access returns 404 (anti-enumeration).
 *
 * tenant_id is read lazily per action, never cached in the constructor
 * (citing the 030-vendor-audit constructor-caching bug).
 */
class SearchController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected SearchServiceInterface $searchService,
    ) {
        $this->guard = 'tenant-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:search-query-log.show'])->only(['queryLog']);
    }

    protected function tenantId(): ?int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        return $tenantId === null ? null : (int) $tenantId;
    }

    /**
     * View the authenticated tenant's search query log.
     */
    public function queryLog(Request $request): JsonResponse
    {
        try {
            $tenantId = $this->tenantId();

            if ($tenantId === null) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            // Naming another tenant is treated as "no such log", never as a
            // filtered-empty 200 and never as 403 (anti-enumeration).
            if ($request->filled('tenantId') && (int) $request->input('tenantId') !== $tenantId) {
                return $this->errorResponse(
                    [],
                    __('basemodule::app.not-found'),
                    404
                );
            }

            $filters = [];

            if ($request->filled('search')) {
                $filters['search'] = (string) $request->input('search');
            }

            if ($request->boolean('zeroResultsOnly')) {
                $filters['zeroResultsOnly'] = true;
            }

            if ($request->filled('dateRange') && is_array($request->input('dateRange'))) {
                $filters['dateRange'] = $request->input('dateRange');
            }

            $data = $this->searchService->getTenantQueryLog(
                tenantId: $tenantId,
                filters: $filters,
                perPage: (int) $request->get('per_page', 15),
            );

            return $this->successResponse(new SearchQueryLogCollection($data))->header('Cache-Control', 'private, no-store');
        } catch (Exception $e) {
            report($e);

            return $this->errorResponse(
                [],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }
}
