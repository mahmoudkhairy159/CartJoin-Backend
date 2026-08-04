<?php

declare(strict_types=1);

namespace Modules\OrderReturn\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\OrderReturn\App\Contracts\ReturnServiceInterface;
use Modules\OrderReturn\App\Http\Resources\Admin\OrderReturn\ReturnRequestCollection;
use Modules\OrderReturn\App\Http\Resources\Admin\OrderReturn\ReturnRequestResource;

/**
 * Platform Admin oversight: cross-tenant and deliberately read-only. A
 * return is a tenant's commercial decision; the platform observes it, and
 * every write path lives on the tenant surface.
 */
class OrderReturnController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly ReturnServiceInterface $returnService,
    ) {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:returns.show')->only(['index', 'show']);
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->returnService->listGlobal(
            $request->query(),
            (int) $request->get('per_page', 15),
        );

        return $this->successResponse(
            new ReturnRequestCollection($paginator),
            __('orderreturn::app.returns.list-retrieved'),
        );
    }

    public function show(int $return): JsonResponse
    {
        $found = $this->returnService->findGlobal($return);

        if (! $found) {
            abort(404, __('orderreturn::app.errors.not-found'));
        }

        return $this->successResponse(
            new ReturnRequestResource($found->load(['items', 'shipments', 'statusHistory'])),
            __('orderreturn::app.returns.retrieved'),
        );
    }
}
