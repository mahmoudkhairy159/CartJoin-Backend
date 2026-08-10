<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Http\Controllers\Tenant;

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
        Auth::setDefaultDriver('tenant-api');
        $this->middleware(['auth:tenant-api', 'tenantPermission:dashboard.show']);
    }

    public function show(WidgetRequest $request, string $key): JsonResponse
    {
        $actor = Auth::guard('tenant-api')->user();

        try {
            return $this->successResponse($this->service->widget('tenant-api', (int) $actor->id, $key, (string) $request->input('period', 'today'), (int) app(TenantContextInterface::class)->id()));
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('dashboard::app.not-found'), 404);
        }
    }
}
