<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Loyalty\App\Contracts\LoyaltyProgramServiceInterface;
use Modules\Loyalty\App\Http\Requests\Tenant\LoyaltyListRequest;
use Modules\Loyalty\App\Http\Requests\Tenant\Tier\StoreTierRequest;
use Modules\Loyalty\App\Http\Requests\Tenant\Tier\UpdateTierRequest;

final class LoyaltyTierController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly LoyaltyProgramServiceInterface $service)
    {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
    }

    public function index(LoyaltyListRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->service->listTiers($this->tenantId($request), $request->safe()->except(['page', 'per_page']), (int) $request->integer('per_page', 15))
        );
    }

    public function show(Request $request, string $tier): JsonResponse
    {
        return $this->successResponse($this->service->showTier($this->tenantId($request), $tier));
    }

    public function store(StoreTierRequest $request): JsonResponse
    {
        return $this->successResponse(
            $this->service->createTier($this->tenantId($request), (int) Auth::id(), $request->validated()),
            '',
            201
        );
    }

    public function update(UpdateTierRequest $request, string $tier): JsonResponse
    {
        return $this->successResponse(
            $this->service->updateTier($this->tenantId($request), (int) Auth::id(), $tier, $request->validated())
        );
    }

    public function deactivate(Request $request, string $tier): JsonResponse
    {
        return $this->successResponse(
            $this->service->deactivateTier($this->tenantId($request), (int) Auth::id(), $tier)
        );
    }

    private function tenantId(Request $request): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
