<?php

declare(strict_types=1);

namespace Modules\Loyalty\App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Loyalty\App\Contracts\LoyaltyProgramServiceInterface;

final class LoyaltyProgramController extends Controller
{
    use ApiResponseTrait;

    public function __construct(private readonly LoyaltyProgramServiceInterface $service)
    {
        Auth::setDefaultDriver('tenant-api');
        $this->middleware('auth:tenant-api');
    }

    public function show(Request $request): JsonResponse
    {
        return $this->successResponse($this->service->showProgram($this->tenantId($request)));
    }

    public function update(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->service->upsertProgram($this->tenantId($request), (int) Auth::id(), $request->all())
        );
    }

    public function versions(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->service->listVersions($this->tenantId($request), $request->all(), (int) $request->integer('per_page', 15))
        );
    }

    public function showVersion(Request $request, string $version): JsonResponse
    {
        return $this->successResponse($this->service->showVersion($this->tenantId($request), $version));
    }

    public function storeVersion(Request $request): JsonResponse
    {
        return $this->successResponse(
            $this->service->createDraftVersion($this->tenantId($request), (int) Auth::id(), $request->all()),
            '',
            201
        );
    }

    public function activateVersion(Request $request, string $version): JsonResponse
    {
        return $this->successResponse(
            $this->service->activateVersion($this->tenantId($request), (int) Auth::id(), $version)
        );
    }

    public function pause(Request $request): JsonResponse
    {
        return $this->successResponse($this->service->pauseProgram($this->tenantId($request), (int) Auth::id()));
    }

    public function resume(Request $request): JsonResponse
    {
        return $this->successResponse($this->service->resumeProgram($this->tenantId($request), (int) Auth::id()));
    }

    public function deactivate(Request $request): JsonResponse
    {
        return $this->successResponse($this->service->deactivateProgram($this->tenantId($request), (int) Auth::id()));
    }

    private function tenantId(Request $request): int
    {
        return (int) $request->user()->tenant_id;
    }
}
