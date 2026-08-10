<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Http\Requests\Tenant\Payment\ApproveManualCaptureRequest;
use Modules\Payment\App\Http\Requests\Tenant\Payment\RejectManualCaptureRequest;
use Modules\Payment\App\Http\Resources\Admin\Payment\PaymentCollection;
use Modules\Payment\App\Http\Resources\Admin\Payment\PaymentResource;
use Modules\TenantAdmin\App\Models\TenantAdmin;

class PaymentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly PaymentServiceInterface $paymentService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:payments.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:payments.capture.confirm')->only(['approve', 'reject']);
    }

    /**
     * The tenant is taken from the authenticated admin's own record. It must
     * never come from a client-supplied header or body — otherwise anyone
     * could page through another tenant's payment ledger by incrementing a
     * header value (constitution: tenant isolation).
     */
    protected function resolvedTenantId(): int
    {
        $tenantId = app(TenantContextInterface::class)->id();

        if ($tenantId === null) {
            throw new TenantContextMissing(static::class);
        }

        return $tenantId;
    }

    /**
     * Display a listing of the tenant's payments.
     */
    public function index(Request $request): JsonResponse
    {
        $paginator = $this->paymentService->listPayments(
            $this->resolvedTenantId(),
            $request->query(),
            (int) $request->get('per_page', 15),
        );

        return $this->successResponse(new PaymentCollection($paginator));
    }

    /**
     * Display the specified payment.
     */
    public function show(int $payment): JsonResponse
    {
        return $this->successResponse(
            new PaymentResource(
                $this->paymentService->getPayment($payment, $this->resolvedTenantId())
            )
        );
    }

    /**
     * Approve a manual-capture payment (bank transfer / COD).
     *
     * POST /api/tenant/v1/payments/{payment}/approve
     */
    public function approve(ApproveManualCaptureRequest $request, int $payment): JsonResponse
    {
        // Resolve through the tenant-scoped finder first so a cross-tenant id
        // 404s before any state is touched.
        $this->paymentService->getPayment($payment, $this->resolvedTenantId());

        $result = $this->paymentService->approveManualCapture(
            $payment,
            TenantAdmin::class,
            (int) $request->user()->id,
        );

        return $this->successResponse(
            new PaymentResource($result),
            __('payment::app.manual-capture.approved')
        );
    }

    /**
     * Reject a manual-capture payment.
     *
     * POST /api/tenant/v1/payments/{payment}/reject
     */
    public function reject(RejectManualCaptureRequest $request, int $payment): JsonResponse
    {
        $this->paymentService->getPayment($payment, $this->resolvedTenantId());

        $result = $this->paymentService->rejectManualCapture(
            $payment,
            (string) $request->input('reason'),
            TenantAdmin::class,
            (int) $request->user()->id,
        );

        return $this->successResponse(
            new PaymentResource($result),
            __('payment::app.manual-capture.rejected')
        );
    }
}
