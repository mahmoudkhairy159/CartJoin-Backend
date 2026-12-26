<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers\Admin;

use App\Support\PerPage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Http\Requests\StaffInvoiceIndexRequest;
use Modules\Invoice\App\Http\Resources\Admin\Invoice\InvoiceCollection;
use Modules\Invoice\App\Http\Resources\Admin\Invoice\InvoiceResource;

class InvoiceController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly InvoiceServiceInterface $invoiceService,
    ) {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:invoices.show')->only(['index', 'show']);
    }

    /**
     * Cross-tenant, read-only (design doc §3: Platform Admin is oversight
     * only — no admin surface issues/cancels an invoice).
     */
    public function index(StaffInvoiceIndexRequest $request): JsonResponse
    {
        $paginator = $this->invoiceService->listGlobal(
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
        $found = $this->invoiceService->findGlobal($invoice);

        if (! $found) {
            abort(404, __('invoice::app.errors.not-found'));
        }

        return $this->successResponse(
            new InvoiceResource($found),
            __('invoice::app.invoices.retrieved'),
        );
    }
}
