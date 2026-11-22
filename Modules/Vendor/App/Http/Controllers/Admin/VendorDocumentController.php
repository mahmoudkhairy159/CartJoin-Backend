<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Admin;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Vendor\App\Contracts\VendorDocumentServiceInterface;
use Modules\Vendor\App\Http\Requests\Admin\VendorDocument\StoreVendorDocumentRequest;
use Modules\Vendor\App\Http\Requests\Admin\VendorDocument\UpdateVendorDocumentRequest;
use Modules\Vendor\App\Http\Requests\Admin\VendorDocument\UpdateVendorDocumentStatusRequest;
use Modules\Vendor\App\resources\Admin\VendorDocument\VendorDocumentCollection;
use Modules\Vendor\App\resources\Admin\VendorDocument\VendorDocumentResource;

/**
 * Platform-admin management of vendor verification documents (full CRUD plus
 * approve/reject). The admin guard is global, so lookups are not vendor-scoped.
 */
class VendorDocumentController extends BaseController
{
    protected string $guard;

    protected array $_config;

    public function __construct(
        protected VendorDocumentServiceInterface $vendorDocumentService
    ) {
        $this->guard = 'admin-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['permission:vendor-documents.show'])->only(['index', 'show']);
        $this->middleware(['permission:vendor-documents.create'])->only(['store']);
        $this->middleware(['permission:vendor-documents.update'])->only(['update']);
        $this->middleware(['permission:vendor-documents.destroy'])->only(['destroy']);
        $this->middleware(['permission:vendor-documents.approve'])->only(['approve']);
        $this->middleware(['permission:vendor-documents.reject'])->only(['reject']);
    }

    protected function getService(): VendorDocumentServiceInterface
    {
        return $this->vendorDocumentService;
    }

    protected function resourceClass(): string
    {
        return VendorDocumentResource::class;
    }

    protected function collectionClass(): string
    {
        return VendorDocumentCollection::class;
    }

    protected function indexFilters(Request $request): array
    {
        return $request->only(['search', 'vendorId', 'type', 'status', 'expiry']);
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
        return __('vendor::app.admin.vendor_documents.created-successfully');
    }

    protected function updatedMessage(): string
    {
        return __('vendor::app.admin.vendor_documents.updated-successfully');
    }

    protected function deletedMessage(): string
    {
        return __('vendor::app.admin.vendor_documents.deleted-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('vendor::app.admin.vendor_documents.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        return $this->handleIndex($request);
    }

    public function store(StoreVendorDocumentRequest $request): JsonResponse
    {
        return $this->handleStore($request);
    }

    public function show(int $id): JsonResponse
    {
        return $this->handleShow($id)->header('Cache-Control', 'private, no-store');
    }

    public function update(UpdateVendorDocumentRequest $request, int $id): JsonResponse
    {
        return $this->handleUpdate($request, $id);
    }

    public function destroy(int $id): JsonResponse
    {
        return $this->handleDestroy($id);
    }

    public function approve(UpdateVendorDocumentStatusRequest $request, int $id): JsonResponse
    {
        try {
            $this->vendorDocumentService->approve($id);

            return $this->messageResponse(
                __('vendor::app.admin.vendor_documents.approved-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }

    public function reject(UpdateVendorDocumentStatusRequest $request, int $id): JsonResponse
    {
        try {
            $this->vendorDocumentService->reject($id);

            return $this->messageResponse(
                __('vendor::app.admin.vendor_documents.rejected-successfully'),
                true,
                200
            );
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
