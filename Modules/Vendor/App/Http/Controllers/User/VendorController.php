<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Vendor\App\Contracts\VendorServiceInterface;
use Modules\Vendor\App\resources\User\Vendor\VendorCollection;
use Modules\Vendor\App\resources\User\Vendor\VendorResource;

/**
 * Storefront-facing (user-api guard) read-only vendor browsing.
 *
 * Customers see only active vendors and their public descriptive fields.
 * No auth-scoped permission middleware — authenticated users only.
 */
class VendorController extends Controller
{
    use ApiResponseTrait;

    protected string $guard;

    public function __construct(
        protected VendorServiceInterface $vendorService
    ) {
        $this->guard = 'user-api';

        Auth::setDefaultDriver($this->guard);

        $this->middleware('auth:'.$this->guard);
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->vendorService->getAll(
                ['isActive' => 1],
                with: ['translations'],
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new VendorCollection($data));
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
            $vendor = $this->vendorService->findOneById($id, with: ['translations']);

            return $this->successResponse(new VendorResource($vendor));
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('vendor::app.admin.vendors.not-found'),
                404
            );
        }
    }

    public function getBySlug(string $slug): JsonResponse
    {
        try {
            $vendor = $this->vendorService->findBySlug($slug);

            return $this->successResponse(new VendorResource($vendor));
        } catch (\Exception $e) {
            return $this->errorResponse(
                [$e->getMessage()],
                __('vendor::app.admin.vendors.not-found'),
                404
            );
        }
    }
}
