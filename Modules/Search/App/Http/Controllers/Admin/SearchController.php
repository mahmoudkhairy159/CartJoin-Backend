<?php

declare(strict_types=1);

namespace Modules\Search\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Search\App\Contracts\SearchServiceInterface;
use Modules\Search\App\resources\Admin\SearchQueryLog\SearchQueryLogCollection;

/**
 * Admin search query log controller (REQ-037-005).
 *
 * Platform Admin can view search query logs across all tenants,
 * optionally filtered by a specific tenantId.
 */
class SearchController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected SearchServiceInterface $searchService,
    ) {
        $this->guard = 'admin-api';
        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:search-query-log.show'])->only(['queryLog']);
    }

    /**
     * View search query logs across all tenants, optionally filtered.
     */
    public function queryLog(Request $request): JsonResponse
    {
        try {
            $filters = [];

            if ($request->filled('search')) {
                $filters['search'] = (string) $request->input('search');
            }

            if ($request->filled('tenantId')) {
                $filters['tenantId'] = (int) $request->input('tenantId');
            }

            if ($request->boolean('zeroResultsOnly')) {
                $filters['zeroResultsOnly'] = true;
            }

            if ($request->filled('dateRange') && is_array($request->input('dateRange'))) {
                $filters['dateRange'] = $request->input('dateRange');
            }

            $data = $this->searchService->getQueryLog(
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
