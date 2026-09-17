<?php

declare(strict_types=1);

namespace Modules\Dashboard\App\Http\Controllers\Admin;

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
        Auth::setDefaultDriver('admin-api');
        $this->middleware(['auth:admin-api', 'permission:dashboard.show']);
    }

    public function show(WidgetRequest $request, string $key): JsonResponse
    {
        try {
            $tenantId = $request->filled('tenantId') ? (int) $request->input('tenantId') : null;

            return $this->successResponse($this->service->widget('admin-api', (int) Auth::guard('admin-api')->id(), $key, (string) $request->input('period', 'today'), $tenantId));
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('dashboard::app.not-found'), 404);
        }
    }
}
