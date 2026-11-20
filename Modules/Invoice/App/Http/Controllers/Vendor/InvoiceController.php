<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers\Vendor;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PerPage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Http\Resources\Vendor\Invoice\InvoiceCollection;
use Modules\Invoice\App\Http\Resources\Vendor\Invoice\InvoiceResource;

class InvoiceController
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly InvoiceServiceInterface $invoiceService,
    ) {}

    /**
     * Own product lines only, dual-scoped (vendor_id via the denormalized
     * invoice_items.vendor_id + the active tenant workspace resolved by
     * ResolveVendorTenantMiddleware, which also enforces the `approved`
     * tenant_vendors link). Response redacts buyer email/phone
     * (Vendor\Invoice\BaseInvoiceResource via InvoiceCollection,
     * REQ-078-013).
     *
     * BE-2 item 8: the free-text `search` is remapped to `vendor_search` —
     * the vendor variant matches ONLY invoice numbers and order numbers,
     * never buyer email/phone/name (PII oracle, audit M8).
     */
    public function index(Request $request): JsonResponse
    {
        $tenantId = $this->resolveTenantId($request);
        $vendorId = $this->resolveVendorId();

        $filters = $request->query();
        if (array_key_exists('search', $filters)) {
            $filters['vendor_search'] = array_pull($filters, 'search');
        }

        $paginator = $this->invoiceService->listForVendor(
            $vendorId,
            $tenantId,
            $filters,
            PerPage::cap($request->get('per_page')),
        );

        return $this->successResponse(
            new InvoiceCollection($paginator),
            __('invoice::app.invoices.list-retrieved'),
        );
    }

    /**
     * One invoice, same dual scope as index(). Mirrors the Admin/User show:
     * a miss is a 404 with no distinction between "does not exist", "other
     * tenant" and "no line of mine" (anti-enumeration).
     *
     * Deliberately does NOT `->load(['items','orders'])` the way the Admin and
     * User controllers do: findForVendor already eager-loaded both constrained
     * to this vendor, and a reload would refetch them unscoped and leak
     * another vendor's lines (REQ-078-013).
     */
    public function show(Request $request, int $invoice): JsonResponse
    {
        $found = $this->invoiceService->findForVendor(
            $this->resolveVendorId(),
            $this->resolveTenantId($request),
            $invoice,
        );

        if (! $found) {
            abort(404, __('invoice::app.errors.not-found'));
        }

        return $this->successResponse(
            new InvoiceResource($found),
            __('invoice::app.invoices.retrieved'),
        );
    }

    /**
     * The authenticated vendor admin's OWNING VENDOR id — `auth('vendor-api')`
     * resolves a VendorAdmin, so `->id()` is that admin's own primary key,
     * NOT the vendor it belongs to (mirrors Refund\Vendor\RefundController).
     */
    protected function resolveVendorId(): int
    {
        return (int) auth('vendor-api')->user()?->vendor_id;
    }

    protected function resolveTenantId(Request $request): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }
}
