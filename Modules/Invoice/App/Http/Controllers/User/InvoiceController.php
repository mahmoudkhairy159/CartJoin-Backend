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
use Modules\Invoice\App\Http\Resources\User\Invoice\InvoiceCollection;
use Modules\Invoice\App\Http\Resources\User\Invoice\InvoiceResource;

class InvoiceController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly InvoiceServiceInterface $invoiceService,
    ) {
        Auth::setDefaultDriver('user-api');
        $this->middleware('auth:user-api');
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

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->invoiceService->listForUser(
            $this->resolvedUserId(),
            $this->resolvedTenantId(),
            $request->query(),
            (int) $request->get('per_page', 15),
        );

        return $this->successResponse(
            new InvoiceCollection($paginator),
            __('invoice::app.invoices.list-retrieved'),
        );
    }

    /**
     * Own invoice only — 404 (not 403) for another user's invoice, matching
     * the project's cross-tenant/cross-owner convention.
     */
    public function pdf(int $invoice): JsonResponse|\Symfony\Component\HttpFoundation\StreamedResponse
    {
        $found = $this->invoiceService->findForUser(
            $this->resolvedUserId(),
            $this->resolvedTenantId(),
            $invoice,
        );

        if (! $found) {
            abort(404, __('invoice::app.errors.not-found'));
        }

        if (empty($found->pdf_path)) {
            return $this->successResponse(['status' => 'pending'], __('invoice::app.invoices.not-ready'), 202);
        }

        $disk = config('invoice.pdf_disk', 'local');

        return Storage::disk($disk)->download($found->pdf_path, $found->invoice_number.'.pdf');
    }
}
