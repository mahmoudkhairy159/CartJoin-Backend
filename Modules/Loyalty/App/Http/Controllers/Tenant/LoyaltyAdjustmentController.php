<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Loyalty\App\Contracts\LoyaltyAdjustmentServiceInterface;
use Modules\Loyalty\App\Http\Requests\Tenant\Adjustment\DecideAdjustmentRequest;
use Modules\Loyalty\App\Http\Requests\Tenant\Adjustment\StoreAdjustmentRequest;
use Modules\Loyalty\App\Http\Requests\Tenant\LoyaltyListRequest;

final class LoyaltyAdjustmentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly LoyaltyAdjustmentServiceInterface $service)
    {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
    }

    public function index(LoyaltyListRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->service->list($this->tenantId($request), $request->safe()->except(['page', 'per_page']), (int) $request->integer('per_page', 15))
        );
    }

    public function store(StoreAdjustmentRequest $request, string $account): JsonResponse
    {
        return $this->successResponse(
            $this->service->submit($this->tenantId($request), (int) Auth::id(), $account, $request->validated()),
            '',
            201
        );
    }

    public function approve(DecideAdjustmentRequest $request, string $adjustment): JsonResponse
    {
        return $this->successResponse(
            $this->service->approve($this->tenantId($request), (int) Auth::id(), $adjustment, (string) $request->validated('decision_note'), stepUpVerified: true)
        );
    }

    public function reject(DecideAdjustmentRequest $request, string $adjustment): JsonResponse
    {
        return $this->successResponse(
            $this->service->reject($this->tenantId($request), (int) Auth::id(), $adjustment, (string) $request->validated('decision_note'), stepUpVerified: true)
        );
    }

    private function tenantId(Request $request): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
