<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Controllers\Admin;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Payment\App\Services\PaymentService;

class PaymentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PaymentService $paymentService,
    ) {
        Auth::setDefaultDriver('admin-api');
        $this->middleware('auth:admin-api');
        $this->middleware('permission:payments.transactions.show')->only(['index', 'show']);
    }

    /**
     * Display a cross-tenant listing of payments.
     */
    public function index(Request $request): JsonResponse
    {
        // Admin sees all tenants — tenantId 0 is a sentinel meaning "no scope".
        // The service's listPayments scopes by tenant_id; for a true global
        // view, a dedicated admin repository method would be needed. For now,
        // admin queries per-tenant via the X-Tenant-ID header.
        $tenantId = (int) $request->header('X-Tenant-ID', 0);

        return $this->successResponse(
            $this->paymentService->listPayments($tenantId)
        );
    }

    /**
     * Display the specified payment (cross-tenant read).
     */
    public function show(Request $request, int $payment): JsonResponse
    {
        $tenantId = (int) $request->header('X-Tenant-ID', 0);

        return $this->successResponse(
            $this->paymentService->getPayment($payment, $tenantId)
        );
    }
}
