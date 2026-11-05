<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Dashboard\App\Contracts\DashboardServiceInterface;
use Modules\Dashboard\App\Http\Requests\WidgetRequest;

class DashboardController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly DashboardServiceInterface $service)
    {
        Auth::setDefaultDriver('vendor-api');
        $this->middleware(['auth:vendor-api', 'vendorPermission:dashboard.show']);
    }

    public function show(WidgetRequest $request, string $key): JsonResponse
    {
        $actor = Auth::guard('vendor-api')->user();

        try {
            return $this->successResponse($this->service->widget('vendor-api', (int) $actor->id, $key, (string) $request->input('period', 'today'), (int) app(TenantContextInterface::class)->id(), (int) $actor->vendor_id));
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('dashboard::app.not-found'), 404);
        }
    }

    /**
     * Combine every vendor-api widget key (`overview, sales, open_orders,
     * low_stock, product_review, sales_trend, orders_by_status, top_products,
     * recent_orders, low_stock_items`) for one `period` into a single
     * response — purely additive alongside `show()`; existing per-key requests
     * are untouched.
     */
    public function summary(WidgetRequest $request): JsonResponse
    {
        $actor = Auth::guard('vendor-api')->user();

        try {
            return $this->successResponse($this->service->vendorSummary(
                (int) $actor->id,
                (string) $request->input('period', 'today'),
                (int) app(TenantContextInterface::class)->id(),
                (int) $actor->vendor_id,
            ));
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('dashboard::app.not-found'), 404);
        }
    }
}
