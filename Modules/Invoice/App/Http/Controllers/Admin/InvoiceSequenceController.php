<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Invoice\App\Contracts\InvoiceNumberGeneratorInterface;

class InvoiceSequenceController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly InvoiceNumberGeneratorInterface $numberGenerator,
    ) {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:invoices.export')->only(['integrity']);
    }

    /**
     * Cross-tenant read-only gap report (REQ-078-014): compares each
     * `invoice_number_sequences` row's `last_number` against the actual
     * count of documents issued for that (tenant_id, series, period).
     * Optionally scoped to a single tenant via `?tenant_id=`.
     */
    public function integrity(Request $request): JsonResponse
    {
        $tenantId = $request->filled('tenant_id') ? (int) $request->query('tenant_id') : null;

        return $this->successResponse(
            $this->numberGenerator->integrityReport($tenantId),
            __('invoice::app.sequences.integrity-retrieved'),
        );
    }
}
