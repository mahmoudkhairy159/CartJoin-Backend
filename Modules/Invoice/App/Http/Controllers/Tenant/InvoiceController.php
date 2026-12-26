<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Support\PerPage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Http\Requests\StaffInvoiceIndexRequest;
use Modules\Invoice\App\Http\Requests\Tenant\Invoice\CancelInvoiceRequest;
use Modules\Invoice\App\Http\Resources\Tenant\Invoice\InvoiceCollection;
use Modules\Invoice\App\Http\Resources\Tenant\Invoice\InvoiceResource;
use Modules\Invoice\App\Jobs\ExportInvoicesJob;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly InvoiceServiceInterface $invoiceService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:invoices.show')->only(['index', 'show', 'pdf']);
        $this->middleware('tenantPermission:invoices.cancel')->only('cancel');
        $this->middleware('tenantPermission:invoices.export')->only('export');
    }

    /**
     * Tenant identity comes from the authenticated claim only — never from a
     * client-supplied X-Tenant-ID (constitution: tenant isolation).
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    public function index(StaffInvoiceIndexRequest $request): JsonResponse
    {
        $paginator = $this->invoiceService->list(
            $this->resolvedTenantId(),
            $request->filters(),
            PerPage::cap($request->validated('per_page')),
        );

        return $this->successResponse(
            new InvoiceCollection($paginator),
            __('invoice::app.invoices.list-retrieved'),
        );
    }

    public function show(int $invoice): JsonResponse
    {
        $found = $this->invoiceService->detailForTenant($this->resolvedTenantId(), $invoice);

        if (! $found) {
            abort(404, __('invoice::app.errors.not-found'));
        }

        return $this->successResponse(
            new InvoiceResource($found),
            __('invoice::app.invoices.retrieved'),
        );
    }

    public function cancel(CancelInvoiceRequest $request, int $invoice): JsonResponse
    {
        $found = $this->invoiceService->findForTenant($this->resolvedTenantId(), $invoice);

        if (! $found) {
            abort(404, __('invoice::app.errors.not-found'));
        }

        // InvalidInvoiceTransitionException self-renders a 422 (see its
        // render() method) — no local catch needed. The cancelling actor is
        // persisted on the invoice with the reason and timestamp (BE-2 item 5).
        $cancelled = $this->invoiceService->cancel(
            $found,
            (string) $request->validated('reason'),
            Auth::guard('tenant-api')->user(),
        );

        return $this->successResponse(
            new InvoiceResource($cancelled),
            __('invoice::app.invoices.cancelled'),
        );
    }

    /**
     * 200 + streamed file once `pdf_path` is set, otherwise 202 "rendering"
     * (contracts/endpoints.md's chosen convention, consistent with the User
     * surface's equivalent action).
     */
    public function pdf(int $invoice): JsonResponse|StreamedResponse
    {
        $found = $this->invoiceService->findForTenant($this->resolvedTenantId(), $invoice);

        if (! $found) {
            abort(404, __('invoice::app.errors.not-found'));
        }

        $disk = Storage::disk(config('invoice.pdf_disk', 'local'));
        if (empty($found->pdf_path) || ! $disk->exists($found->pdf_path)) {
            // BE-2 item 1: a numberless DRAFT has no legal document to
            // render — 202 pending without queueing a render job that would
            // only skip itself.
            if ($found->invoice_number !== null) {
                $this->invoiceService->render($found);
            }

            return $this->successResponse(['status' => 'pending'], __('invoice::app.invoices.not-ready'), 202)
                ->header('Cache-Control', 'private, no-store');
        }

        return $disk->download($found->pdf_path, $found->invoice_number.'.pdf', [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function export(StaffInvoiceIndexRequest $request): JsonResponse
    {
        $trackingId = (string) Str::uuid();

        ExportInvoicesJob::dispatch($this->resolvedTenantId(), $trackingId, $request->filters())->onQueue('exports');

        return $this->successResponse(['tracking_id' => $trackingId], __('invoice::app.invoices.export-queued'));
    }
}
