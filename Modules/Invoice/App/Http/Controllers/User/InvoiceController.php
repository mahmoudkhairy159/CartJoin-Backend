<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Http\Requests\User\Invoice\InvoiceIndexRequest;
use Modules\Invoice\App\Http\Resources\User\Invoice\InvoiceCollection;
use Modules\Invoice\App\Http\Resources\User\Invoice\InvoiceResource;
use Modules\Order\App\Contracts\OrderServiceInterface;
use Modules\Order\App\Enums\OrderStatus;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly InvoiceServiceInterface $invoiceService,
        protected readonly OrderServiceInterface $orderService,
    ) {
        Auth::setDefaultDriver('user-api');
        // JWT auth is enforced by Invoice/routes/api.php; the explicit guest
        // routes authenticate their restricted capability before this controller.
    }

    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    protected function resolvedUserId(): int
    {
        return (int) Auth::guard('user-api')->id();
    }

    public function index(InvoiceIndexRequest $request): JsonResponse
    {
        $filters = $request->safe()->except(['page', 'per_page', 'search']);
        if ($request->filled('search')) {
            $filters['purchase_search'] = trim($request->validated('search'));
        }

        $paginator = $this->invoiceService->listForUser(
            $this->resolvedUserId(),
            $this->resolvedTenantId(),
            $filters,
            (int) $request->validated('per_page', 15),
        );

        return $this->successResponse(
            new InvoiceCollection($paginator),
            __('invoice::app.invoices.list-retrieved'),
        );
    }

    /**
     * 079-multi-vendor-checkout: the buyer's only way to see order-level
     * detail (REQ-079-008) — the per-vendor order breakdown is nested here,
     * never exposed as a standalone Order resource on this guard.
     */
    public function show(int $invoice): JsonResponse
    {
        $found = $this->invoiceService->findForUser(
            $this->resolvedUserId(),
            $this->resolvedTenantId(),
            $invoice,
        );

        if (! $found) {
            abort(404, __('invoice::app.errors.not-found'));
        }

        return $this->successResponse(
            new InvoiceResource($found->load(['items.translations', 'orders.items', 'orders.vendor.translations', 'orders.addresses', 'currency', 'payments'])),
            __('invoice::app.invoices.retrieved'),
        );
    }

    /**
     * 079-multi-vendor-checkout: cancels one of the invoice's child orders
     * without affecting siblings (REQ-079-008, REQ-079-012). Delegates to
     * Order's own OrderServiceInterface::updateStatus() cross-module — no
     * cancellation logic is duplicated here.
     */
    public function cancelOrder(Request $request, int $invoice, int $order): JsonResponse
    {
        $foundInvoice = $this->invoiceService->findForUser(
            $this->resolvedUserId(),
            $this->resolvedTenantId(),
            $invoice,
        );

        if (! $foundInvoice) {
            abort(404, __('invoice::app.errors.not-found'));
        }

        $foundOrder = $this->invoiceService->findOrderForBuyer($foundInvoice, $order);

        if (! $foundOrder) {
            abort(404, __('order::app.errors.not-found'));
        }

        $actor = Auth::guard('user-api')->user();

        $updated = $this->orderService->updateStatus(
            $foundOrder,
            OrderStatus::CANCELLED,
            $actor,
            $request->input('reason', ''),
        );

        return $this->successResponse(
            [
                'id' => $updated->id,
                'order_number' => $updated->order_number,
                'status' => $updated->status?->value,
                'status_label' => $updated->status?->label(),
            ],
            __('order::app.orders.cancelled'),
        );
    }

    /**
     * Own invoice only — 404 (not 403) for another user's invoice, matching
     * the project's cross-tenant/cross-owner convention.
     */
    public function pdf(int $invoice): JsonResponse|StreamedResponse
    {
        $found = $this->invoiceService->findForUser(
            $this->resolvedUserId(),
            $this->resolvedTenantId(),
            $invoice,
        );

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
}
