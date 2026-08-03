<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Controllers\Tenant;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Payment\App\Http\Requests\Tenant\Payment\ApproveManualCaptureRequest;
use Modules\Payment\App\Http\Requests\Tenant\Payment\RejectManualCaptureRequest;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Services\PaymentService;
use Modules\TenantAdmin\App\Models\TenantAdmin;

class PaymentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PaymentService $paymentService,
    ) {}

    /**
     * Display a listing of the tenant's payments.
     */
    public function index(Request $request): JsonResponse
    {
        $tenantId = (int) $request->header('X-Tenant-ID');

        return $this->successResponse(
            $this->paymentService->listPayments($tenantId)
        );
    }

    /**
     * Display the specified payment.
     */
    public function show(Request $request, int $payment): JsonResponse
    {
        $tenantId = (int) $request->header('X-Tenant-ID');

        return $this->successResponse(
            $this->paymentService->getPayment($payment, $tenantId)
        );
    }

    /**
     * Approve a manual-capture payment (bank transfer / COD).
     *
     * POST /api/tenant/v1/payments/{payment}/approve
     */
    public function approve(ApproveManualCaptureRequest $request, Payment $payment): JsonResponse
    {
        $tenantId = (int) $request->header('X-Tenant-ID');

        // Verify payment belongs to this tenant (404 on cross-tenant).
        $this->paymentService->getPayment($payment->id, $tenantId);

        $actorId = (int) $request->user()->id;
        $result = $this->paymentService->approveManualCapture(
            $payment->id,
            TenantAdmin::class,
            $actorId,
        );

        return $this->successResponse($result, __('payment::app.manual-capture.approved'));
    }

    /**
     * Reject a manual-capture payment.
     *
     * POST /api/tenant/v1/payments/{payment}/reject
     */
    public function reject(RejectManualCaptureRequest $request, Payment $payment): JsonResponse
    {
        $tenantId = (int) $request->header('X-Tenant-ID');

        // Verify payment belongs to this tenant (404 on cross-tenant).
        $this->paymentService->getPayment($payment->id, $tenantId);

        $actorId = (int) $request->user()->id;
        $result = $this->paymentService->rejectManualCapture(
            $payment->id,
            $request->input('reason'),
            TenantAdmin::class,
            $actorId,
        );

        return $this->successResponse($result, __('payment::app.manual-capture.rejected'));
    }
}
