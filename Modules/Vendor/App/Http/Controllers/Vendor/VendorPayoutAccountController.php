<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Vendor;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Vendor\App\Contracts\VendorPayoutAccountServiceInterface;
use Modules\Vendor\App\Exceptions\DuplicatePayoutAccountException;
use Modules\Vendor\App\Http\Requests\Vendor\VendorPayoutAccount\StoreVendorPayoutAccountRequest;
use Modules\Vendor\App\Http\Requests\Vendor\VendorPayoutAccount\UpdateVendorPayoutAccountRequest;
use Modules\Vendor\App\resources\Vendor\VendorPayoutAccount\VendorPayoutAccountCollection;
use Modules\Vendor\App\resources\Vendor\VendorPayoutAccount\VendorPayoutAccountResource;

/**
 * Vendor portal (vendor-api guard) self-service payout-account management.
 *
 * Every query/mutation is DUAL-scoped: `vendor_id` (from the JWT) AND
 * `tenant_id` (from the `X-Tenant-ID` workspace resolved + validated as
 * `approved` by `ResolveVendorTenantMiddleware`). Cross-vendor OR
 * cross-tenant access maps to a 404, never a 403 (Constitution Principle IV).
 * `is_verified` is admin-only — the portal can never set it.
 */
class VendorPayoutAccountController extends BaseController
{
    protected string $guard;

    protected array $_config;

    protected ?int $vendorID;

    protected ?int $tenantID;

    public function __construct(
        protected VendorPayoutAccountServiceInterface $vendorPayoutAccountService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->vendorID = Auth::guard('vendor-api')->user()?->vendor_id;
        // tenant_id resolved + validated by ResolveVendorTenantMiddleware,
        // never from the body (Principle I/IV).
        $this->tenantID = (int) request()->input('tenant_id') ?: null;

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:vendor-payout-accounts.show'])->only(['index', 'show']);
        $this->middleware(['vendorPermission:vendor-payout-accounts.create'])->only(['store']);
        $this->middleware(['vendorPermission:vendor-payout-accounts.update'])->only(['update']);
        $this->middleware(['vendorPermission:vendor-payout-accounts.destroy'])->only(['destroy']);
    }

    protected function getService(): VendorPayoutAccountServiceInterface
    {
        return $this->vendorPayoutAccountService;
    }

    protected function resourceClass(): string
    {
        return VendorPayoutAccountResource::class;
    }

    protected function collectionClass(): string
    {
        return VendorPayoutAccountCollection::class;
    }

    protected function createdMessage(): string
    {
        return __('vendor::app.vendor.vendor_payout_accounts.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('vendor::app.vendor.vendor_payout_accounts.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('vendor::app.vendor.vendor_payout_accounts.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('vendor::app.vendor.vendor_payout_accounts.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        try {
            // Dual-scoped: vendor_id (JWT) AND tenant_id (resolved workspace).
            $data = $this->vendorPayoutAccountService->listByVendorAndTenantId(
                $this->vendorID,
                $this->tenantID,
                $request->only(['search', 'provider', 'isVerified']),
                with: ['tenant'],
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new VendorPayoutAccountCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreVendorPayoutAccountRequest $request): JsonResponse
    {
        try {
            // vendor_id + tenant_id from auth/resolved context, never the body;
            // is_verified stripped in service.
            $this->vendorPayoutAccountService->createForVendor(
                $request->validated(),
                $this->vendorID,
                $this->tenantID
            );

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (DuplicatePayoutAccountException $e) {
            return $this->errorResponse([], $e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $account = $this->vendorPayoutAccountService->findOneByVendorAndTenantId(
                $this->vendorID,
                $this->tenantID,
                $id,
                ['tenant']
            );

            return $this->successResponse(new VendorPayoutAccountResource($account));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateVendorPayoutAccountRequest $request, int $id): JsonResponse
    {
        try {
            // tenant_id and is_verified are stripped inside updateForVendor;
            // the resolved workspace is the dual-scope dimension.
            $this->vendorPayoutAccountService->updateForVendor(
                $request->validated(),
                $id,
                $this->vendorID,
                $this->tenantID
            );

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (DuplicatePayoutAccountException $e) {
            return $this->errorResponse([], $e->getMessage(), 422);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->vendorPayoutAccountService->deleteForVendor($id, $this->vendorID, $this->tenantID);

            return $this->messageResponse($this->deletedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
