<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Vendor\App\Contracts\VendorPayoutAccountServiceInterface;
use Modules\Vendor\App\resources\Tenant\VendorPayoutAccount\VendorPayoutAccountCollection;
use Modules\Vendor\App\resources\Tenant\VendorPayoutAccount\VendorPayoutAccountResource;

/**
 * Tenant-side (tenant-api guard) read-only access to vendor payout accounts.
 *
 * A tenant can only see accounts tied to its marketplace (vendor_payout_accounts.
 * tenant_id). Cross-tenant access maps to a 404, never a 403 (Constitution
 * Principle I). The settlement reference is always masked for the tenant
 * (it is a marketplace host, not the account owner).
 */
class VendorPayoutAccountController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    protected array $_config;

    public function __construct(
        protected VendorPayoutAccountServiceInterface $vendorPayoutAccountService
    ) {
        $this->guard = 'tenant-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['tenantPermission:vendor-payout-accounts.show'])->only(['index', 'show']);
    }

    /**
     * Resolve the authenticated tenant's ID from the active guard.
     * Called within action methods — after auth middleware has run.
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->vendorPayoutAccountService->listByTenantId(
                $this->resolvedTenantId(),
                $request->only(['search', 'vendorId', 'provider', 'isVerified']),
                // Eager-load translations so `vendor.name` display avoids an N+1.
                with: [
                    'vendor.translations',
                    'vendor.tenantVendors' => fn ($query) => $query
                        ->where('tenant_id', $this->resolvedTenantId())
                        ->select('id', 'vendor_id'),
                ],
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new VendorPayoutAccountCollection($data));
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('basemodule::app.something-went-wrong'),
                500
            );
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $account = $this->vendorPayoutAccountService->findOneByTenantId($this->resolvedTenantId(), $id, ['vendor.translations']);

            return $this->successResponse(new VendorPayoutAccountResource($account));
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('vendor::app.tenant.vendor_payout_accounts.not-found'),
                404
            );
        }
    }
}
