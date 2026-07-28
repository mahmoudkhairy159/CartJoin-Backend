<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Vendor\App\Contracts\VendorAddressServiceInterface;
use Modules\Vendor\App\Http\Requests\Admin\VendorAddress\StoreVendorAddressRequest;
use Modules\Vendor\App\Http\Requests\Admin\VendorAddress\UpdateVendorAddressRequest;
use Modules\Vendor\App\resources\Admin\VendorAddress\VendorAddressCollection;
use Modules\Vendor\App\resources\Admin\VendorAddress\VendorAddressResource;

/**
 * Platform-admin management of vendor addresses (full CRUD, global — not
 * tenant-scoped). Mirrors the Admin/TenantVendorController shape.
 */
class VendorAddressController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected VendorAddressServiceInterface $vendorAddressService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:vendors.show'])->only(['index', 'show']);
        $this->middleware(['permission:vendors.create'])->only(['store']);
        $this->middleware(['permission:vendors.update'])->only(['update']);
        $this->middleware(['permission:vendors.destroy'])->only(['destroy']);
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

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'vendorId', 'tenantId', 'type', 'countryId']);
    }

    protected function indexWith(): array
    {
        // Eager-load translations so `vendor.name` display avoids an N+1.
        return ['vendor.translations'];
    }

    protected function showWith(): array
    {
        return ['vendor.translations'];
    }

    protected function createdMessage(): string
    {
        return __('vendor::app.admin.vendors.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('vendor::app.admin.vendors.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('vendor::app.admin.vendors.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('vendor::app.admin.vendors.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreVendorAddressRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id);
    }

    public function update(UpdateVendorAddressRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }
}
