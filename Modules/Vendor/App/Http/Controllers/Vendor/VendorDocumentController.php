<?php

declare(strict_types=1);

namespace Modules\Vendor\App\Http\Controllers\Vendor;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\BaseModule\App\Http\Controllers\BaseController;
use Modules\Vendor\App\Contracts\VendorDocumentServiceInterface;
use Modules\Vendor\App\Http\Requests\Vendor\VendorDocument\StoreVendorDocumentRequest;
use Modules\Vendor\App\resources\Vendor\VendorDocument\VendorDocumentCollection;
use Modules\Vendor\App\resources\Vendor\VendorDocument\VendorDocumentResource;

/**
 * Vendor portal (vendor-api guard) self-service document upload.
 *
 * Dual-scope note (Constitution Principle IV): documents are vendor-scoped
 * (`vendor_documents` has no `tenant_id` column), so the per-row filter is by
 * `vendor_id`. The required tenant dimension is enforced upstream by
 * `ResolveVendorTenantMiddleware`, which rejects any request whose
 * `X-Tenant-ID` does not resolve to an `approved` `tenant_vendors` workspace
 * for the authenticated vendor before this controller is reached. Cross-vendor
 * access still maps to a 404, never a 403. The vendor can only
 * list/show/create documents — it cannot mutate `status` or delete.
 */
class VendorDocumentController extends BaseController
{
    protected string $guard;

    protected array $_config;

    protected ?int $vendorID;

    public function __construct(
        protected VendorDocumentServiceInterface $vendorDocumentService
    ) {
        $this->guard = 'vendor-api';

        Auth::setDefaultDriver($this->guard);
        $this->_config = request('_config') ?? [];
        $this->vendorID = Auth::guard('vendor-api')->user()?->vendor_id;

        $this->middleware('auth:'.$this->guard);
        $this->middleware(['vendorPermission:vendor-documents.show'])->only(['index', 'show']);
        $this->middleware(['vendorPermission:vendor-documents.create'])->only(['store']);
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

    protected function createdMessage(): string
    {
        return __('vendor::app.vendor.vendor_documents.created-successfully');
    }

    protected function notFoundMessage(): string
    {
        return __('vendor::app.vendor.vendor_documents.not-found');
    }

    public function index(Request $request): JsonResponse
    {
        try {
            $data = $this->vendorDocumentService->listByVendorId(
                $this->vendorID,
                $request->only(['search', 'type', 'status', 'expiry']),
                perPage: (int) $request->get('per_page', config('app.pagination.per_page'))
            );

            return $this->successResponse(new VendorDocumentCollection($data));
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function store(StoreVendorDocumentRequest $request): JsonResponse
    {
        try {
            // vendor_id from auth context, never the body; status defaults to pending.
            $this->vendorDocumentService->createForVendor($request->validated(), $this->vendorID);

            return $this->messageResponse($this->createdMessage(), true, 201);
        } catch (\Exception $e) {
            return $this->internalServerErrorResponse($e);
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $document = $this->vendorDocumentService->findOneByVendorId($this->vendorID, $id);

            return $this->successResponse(new VendorDocumentResource($document))->header('Cache-Control', 'private, no-store');
        } catch (\Exception $e) {
            return $this->handleNotFoundException($e);
        }
    }
}
