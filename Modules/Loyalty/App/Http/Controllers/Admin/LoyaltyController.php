<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Loyalty\App\Contracts\LoyaltyReportingServiceInterface;

final class LoyaltyController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly LoyaltyReportingServiceInterface $reporting)
    {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
    }

    public function overview(Request $request): JsonResponse
    {
        return $this->successResponse($this->reporting->platformOverview($request->all()));
    }

    public function reconciliation(Request $request): JsonResponse
    {
        return $this->successResponse($this->reporting->platformReconciliation($request->all()));
    }

    public function riskAlerts(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->reporting->platformRiskAlerts($request->all(), (int) $request->integer('per_page', 15))
        );
    }
}
