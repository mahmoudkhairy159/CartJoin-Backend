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

        // The return row itself carries only soft ids — no tenant name, no
        // order/invoice/customer/vendor context and no money at all. The
        // platform-admin detail screen is an oversight surface, so the whole
        // commercial context is resolved here in one pass rather than leaving
        // the client to render raw foreign keys.
        $found->load([
            'tenant',              // translatable `name` — never a column projection
            'items.orderItem',     // product name / sku / variant / line_total snapshot
            'shipments',
            'statusHistory',
            'statusHistory.changedBy',
            'order',
            'order.vendor',        // null vendor = platform-owned order
            'order.currency',
            'order.user',
            'order.payments',
            'order.invoice',
            'invoice',             // through the order (HasOneThrough)
            'invoice.payments',    // checkout-originated umbrella payments
            'exchangeOrder',
            'approvedBy',
            'refunds',             // through refund_commands.source_type = 'return'
            'receipts',
        ])->loadCount(['items', 'shipments', 'statusHistory']);

        return $this->successResponse(
            new ReturnRequestResource($found),
            __('orderreturn::app.returns.retrieved'),
        );
    }
}
