<?php

declare(strict_types=1);

namespace Modules\Tenant\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Tenant\App\Contracts\TenantSupportSessionInterface;
use Modules\Tenant\App\Http\Requests\Admin\Tenant\OpenTenantSupportSessionRequest;
use Modules\Tenant\App\resources\Admin\Tenant\TenantSupportSessionResource;

final readonly class TenantSupportSessionController
{
    use ApiResponseTrait;

    public function __construct(private TenantSupportSessionInterface $sessions) {}

    public function store(OpenTenantSupportSessionRequest $request, int $tenantId): JsonResponse
    {
        $session = $this->sessions->open($tenantId, $request->user('admin-api'), $request->validated('reason'));

        return $this->successResponse(new TenantSupportSessionResource($session), '', 201)->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, int $tenantId, string $id): JsonResponse
    {
        [$session, $tenant, $counts] = $this->sessions->view($tenantId, $id, $request->user('admin-api'));

        return $this->successResponse(['session' => new TenantSupportSessionResource($session), 'tenant' => $tenant, 'counts' => $counts])
            ->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request, int $tenantId, string $id): JsonResponse
    {
        $this->sessions->revoke($tenantId, $id, $request->user('admin-api'));

        return $this->successResponse(null)->header('Cache-Control', 'private, no-store');
    }
}
