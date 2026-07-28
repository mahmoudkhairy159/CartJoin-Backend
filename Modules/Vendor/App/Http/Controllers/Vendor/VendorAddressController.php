<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Vendor;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Vendor\App\Contracts\VendorAddressServiceInterface;
use Modules\Vendor\App\Http\Requests\Vendor\VendorAddress\StoreVendorAddressRequest;
use Modules\Vendor\App\Http\Requests\Vendor\VendorAddress\UpdateVendorAddressRequest;
use Modules\Vendor\App\resources\Vendor\VendorAddress\VendorAddressCollection;
use Modules\Vendor\App\resources\Vendor\VendorAddress\VendorAddressResource;

/**
 * Vendor portal (vendor-api guard) self-service address management.
 *
 * Dual-scope note (Constitution Principle IV): portal addresses are
 * vendor-scoped (`vendor_addresses.tenant_id` is nullable and intentionally
 * unset from the portal — see `StoreVendorAddressRequest`), so the per-row
 * filter is by `vendor_id`. The required tenant dimension is enforced upstream
 * by `ResolveVendorTenantMiddleware`, which rejects any request whose
 * `X-Tenant-ID` does not resolve to an `approved` `tenant_vendors` workspace
 * for the authenticated vendor before this controller is reached. Cross-vendor
 * access still maps to a 404, never a 403.
 */
class VendorAddressController extends BaseController
{
    protected string $guard;

    protected array $_config;

    protected ?int $vendorID;

    public function __construct(
        protected VendorAddressServiceInterface $vendorAddressService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->vendorID = Auth::guard('vendor-api')->user()?->vendor_id;

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:my-vendor.show'])->only(['index', 'show']);
        $this->middleware(['vendorPermission:my-vendor.update'])->only(['store', 'update', 'destroy']);
    }

    protected function getService(): VendorAddressServiceInterface
    {
        return $this->vendorAddressService;
    }

    protected function resourceClass(): string
    {
        return VendorAddressResource::class;
    }

    protected function collectionClass(): string
    {
        return VendorAddressCollection::class;
    }

    protected function notFoundMessage(): string
    {
        return __('vendor::app.vendor.vendors.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->vendorAddressService->listByVendorId(
                $this->vendorID,
                $request->only(['search', 'type', 'countryId']),
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new VendorAddressCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreVendorAddressRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            // vendor_id from auth context, never the body.
            $data['vendor_id'] = $this->vendorID;

            $this->vendorAddressService->createOne($data);

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $address = $this->vendorAddressService->findOneByVendorId($this->vendorID, $id);

            return $this->successResponse(new VendorAddressResource($address));
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function update(UpdateVendorAddressRequest $request, int $id): JsonResponse
    {
        try {
            // Ensure the record belongs to the acting vendor (404 on miss).
            $this->vendorAddressService->findOneByVendorId($this->vendorID, $id);

            $data = $request->validated();
            // vendor_id is immutable from the portal.
            unset($data['vendor_id']);

            $this->vendorAddressService->updateOne($data, $id);

            return $this->messageResponse($this->updatedMessage(), true, 200);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function destroy(int $id): JsonResponse
    {
        try {
            $this->vendorAddressService->findOneByVendorId($this->vendorID, $id);

            return $this->handleDestroy($id);
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
