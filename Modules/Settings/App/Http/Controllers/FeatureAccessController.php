<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Controllers;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Settings\App\Contracts\FeaturePolicyServiceInterface;

final class FeatureAccessController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly FeaturePolicyServiceInterface $policies,
        private readonly TenantContextInterface $tenancy,
    ) {}

    public function tenant(Request $request): JsonResponse
    {
        $tenantId = $this->tenancy->id();
        $actor = $request->user('tenant-api');
        if ($tenantId === null || $actor === null || (int) $actor->tenant_id !== $tenantId) {
            return $this->notFound();
        }

        return $this->successResponse($this->policies->tenantAccess($tenantId, $actor->hasPermission(...)))
            ->header('Cache-Control', 'private, no-store');
    }

    public function vendor(Request $request): JsonResponse
    {
        $tenantId = $this->tenancy->id();
        $vendorAdmin = $request->user('vendor-api');
        $vendorId = (int) ($vendorAdmin?->vendor_id ?? 0);
        if ($tenantId === null || $vendorId < 1) {
            return $this->notFound();
        }

        return $this->accessResponse(
            $tenantId,
            $this->policies->vendorAccess($tenantId, $vendorId, $vendorAdmin->hasPermission('reviews.respond')),
        );
    }

    public function customer(Request $request): JsonResponse
    {
        $tenantId = $this->tenancy->id();
        $userId = (int) ($request->user('user-api')?->getAuthIdentifier() ?? 0);
        if ($tenantId === null || $userId < 1) {
            return $this->notFound();
        }

        return $this->accessResponse($tenantId, $this->policies->customerAccess($tenantId, $userId));
    }

    private function accessResponse(int $tenantId, array $features): JsonResponse
    {
        return $this->successResponse(['tenant_id' => $tenantId, 'features' => $features])
            ->header('Cache-Control', 'private, no-store');
    }

    private function notFound(): JsonResponse
    {
        return $this->errorResponse([], __('basemodule::app.not-found'), 404)
            ->header('Cache-Control', 'private, no-store');
    }
}
