<?php

declare(strict_types=1);

namespace Modules\Settings\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Settings\App\Contracts\StorefrontEarlyAccessInterface;
use Modules\Settings\App\Http\Requests\Tenant\FeaturePolicy\UpdateStorefrontEarlyAccessRequest;

final class StorefrontEarlyAccessController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly StorefrontEarlyAccessInterface $earlyAccess,
        private readonly TenantContextInterface $context,
    ) {}

    public function show(): JsonResponse
    {
        return $this->successResponse($this->earlyAccess->detail($this->tenantId()))
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(UpdateStorefrontEarlyAccessRequest $request): JsonResponse
    {
        return $this->successResponse($this->earlyAccess->update($this->tenantId(), $request->boolean('opted_in')))
            ->header('Cache-Control', 'private, no-store');
    }

    private function tenantId(): int
    {
        $tenant = $this->context->id();
        abort_unless($tenant !== null && (int) auth('tenant-api')->user()?->tenant_id === $tenant, 404);

        return $tenant;
    }
}
