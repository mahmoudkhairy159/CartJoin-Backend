<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Vendor\App\Contracts\VendorAddressServiceInterface;
use Modules\Vendor\App\resources\Admin\VendorAddress\VendorAddressCollection;
use Modules\Vendor\App\resources\Admin\VendorAddress\VendorAddressResource;

/**
 * Storefront-facing (user-api guard) read-only access to a vendor's public
 * addresses (warehouse/office/returns locations relevant to customers).
 *
 * Authenticated users only — no permission middleware.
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

        $this->middleware('auth:'.$this->guard);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $vendorId = $request->integer('vendor_id');
            if (! $vendorId) {
                return $this->errorResponse(
                    ['vendor_id' => ['The vendor_id query parameter is required.']],
                    __('basemodule::app.validation-error-message'),
                    422
                );
            }

            $data = $this->vendorAddressService->listByVendorId(
                $vendorId,
                $request->only(['search', 'type']),
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new VendorAddressCollection($data));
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
            $address = $this->vendorAddressService->findOneById($id);

            return $this->successResponse(new VendorAddressResource($address));
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('vendor::app.admin.vendors.not-found'),
                404
            );
        }
    }
}
