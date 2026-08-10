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
}
