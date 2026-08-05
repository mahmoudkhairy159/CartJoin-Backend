<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Loyalty\App\Contracts\LoyaltyAdjustmentServiceInterface;

final class LoyaltyAdjustmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly LoyaltyAdjustmentServiceInterface $service)
    {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->service->list($this->tenantId($request), $request->all(), (int) $request->integer('per_page', 15))
        );
    }

    public function store(Request $request, string $account): JsonResponse
    {
        return $this->successResponse(
            $this->service->submit($this->tenantId($request), (int) Auth::id(), $account, $request->all()),
            '',
            201
        );
    }

    public function approve(Request $request, string $adjustment): JsonResponse
    {
        return $this->successResponse(
            $this->service->approve($this->tenantId($request), (int) Auth::id(), $adjustment, (string) $request->input('decision_note', ''))
        );
    }

    public function reject(Request $request, string $adjustment): JsonResponse
    {
        return $this->successResponse(
            $this->service->reject($this->tenantId($request), (int) Auth::id(), $adjustment, (string) $request->input('decision_note', ''))
        );
    }

    private function tenantId(Request $request): int
    {
        return (int) $request->user()->tenant_id;
    }
}
