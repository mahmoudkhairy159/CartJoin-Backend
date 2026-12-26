<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Modules\Vendor\App\Contracts\VendorAddressServiceInterface;
use Modules\Vendor\App\Http\Requests\User\ListVendorAddressesRequest;
use Modules\Vendor\App\resources\User\VendorAddress\VendorAddressCollection;
use Modules\Vendor\App\resources\User\VendorAddress\VendorAddressResource;
use Throwable;

/**
 * Storefront-facing (user-api guard) read-only access to a vendor's public
 * addresses (office and returns locations).
 *
 * Every read requires the address's vendor to be active AND approved for the
 * resolved tenant (TENANCY-001), and the address itself to be tenant-agnostic
 * or explicitly scoped to that tenant (TENANCY-002's rule, reused here).
 * Public for guests (storefront browsing) — no permission middleware.
 */
class VendorAddressController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected VendorAddressServiceInterface $vendorAddressService
    ) {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);

        // No auth middleware — vendor pickup/branch addresses are part of the
        // public maker page guests browse (matching VendorController).
    }

    public function index(ListVendorAddressesRequest $request): JsonResponse
    {
        try {
            $tenantId = $this->resolvedTenantId();

            if ($tenantId === null) {
                return $this->errorResponse(
                    [],
                    __('vendor::app.admin.vendors.not-found'),
                    404
                );
            }

            $data = $this->vendorAddressService->listPublicByVendorForTenant(
                (int) $request->validated('vendor_id'),
                $tenantId,
                $request->safe()->only(['search', 'type']),
                perPage: (int) $request->validated('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new VendorAddressCollection($data));
        } catch (Throwable $error) {
            return $this->unexpectedFailure($error);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $tenantId = $this->resolvedTenantId();

            if ($tenantId === null) {
                return $this->errorResponse(
                    [],
                    __('vendor::app.admin.vendors.not-found'),
                    404
                );
            }

            $address = $this->vendorAddressService->findOnePublicForTenant($id, $tenantId);

            return $this->successResponse(new VendorAddressResource($address));
        } catch (ModelNotFoundException) {
            return $this->errorResponse([], __('vendor::app.admin.vendors.not-found'), 404);
        } catch (Throwable $error) {
            return $this->unexpectedFailure($error);
        }
    }

    private function unexpectedFailure(Throwable $error): JsonResponse
    {
        Log::error('Storefront vendor address read failed.', [
            'route' => request()->route()?->getName(),
            'exception_type' => $error::class,
        ]);

        return $this->errorResponse([], __('basemodule::app.something-went-wrong'), 500);
    }

    /**
     * Resolve the tenant id for storefront scoping via the canonical
     * TenantContext (never from the request body — Constitution Principle I).
     */
    protected function resolvedTenantId(): ?int
    {
        return app(TenantContextInterface::class)->id();
    }
}
