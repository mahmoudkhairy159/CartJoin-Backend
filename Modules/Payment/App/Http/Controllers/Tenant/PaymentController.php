<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Controllers\Tenant;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Exceptions\Tenancy\TenantContextMissing;
use App\Support\PerPage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToReadFile;
use League\Flysystem\UnableToRetrieveMetadata;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Http\Requests\Tenant\ListPaymentsRequest;
use Modules\Payment\App\Http\Requests\Tenant\Payment\ApproveManualCaptureRequest;
use Modules\Payment\App\Http\Requests\Tenant\Payment\RejectManualCaptureRequest;
use Modules\Payment\App\Http\Resources\Admin\Payment\PaymentCollection;
use Modules\Payment\App\Http\Resources\Admin\Payment\PaymentResource;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class PaymentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly PaymentServiceInterface $paymentService,
    ) {
        Auth::setDefaultDriver('tenant-api');

        $this->middleware('auth:tenant-api');
        $this->middleware('tenantPermission:payments.show')->only(['index', 'show']);
        $this->middleware('tenantPermission:payments.capture.confirm')->only(['approve', 'reject', 'proof']);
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
    public function index(ListPaymentsRequest $request): JsonResponse
    {
        $paginator = $this->paymentService->listPayments(
            $this->resolvedTenantId(),
            $request->filters(),
            PerPage::cap($request->validated('per_page')),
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
     * Stream a bank-transfer payment's uploaded proof to an authorized,
     * same-tenant approver. Never a public URL — bytes only, from the
     * private disk, gated by the same permission that guards capture
     * decisions (GAP-001).
     *
     * GET /api/tenant/v1/payments/{payment}/proof
     */
    public function proof(int $payment): JsonResponse|StreamedResponse
    {
        try {
            $file = $this->paymentService->getProofFileForTenant($payment, $this->resolvedTenantId());
            $disk = Storage::disk($file['disk']);
            $response = $disk->response($file['path']);
            $stream = $disk->readStream($file['path']);
        } catch (NotFoundHttpException|UnableToRetrieveMetadata|UnableToReadFile) {
            return $this->errorResponse([], __('payment::app.payment-proof.unavailable'), 404);
        }

        if (! is_resource($stream)) {
            return $this->errorResponse([], __('payment::app.payment-proof.unavailable'), 404);
        }

        // Open the file before sending headers so a missing file can still return JSON.
        $response->setCallback(static function () use ($stream): void {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        });

        Log::info('Bank-transfer proof accessed by tenant approver.', [
            'payment_id' => $payment,
            'tenant_admin_id' => Auth::guard('tenant-api')->id(),
        ]);

        return $response;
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

        try {
            $result = $this->paymentService->approveManualCapture(
                $payment,
                TenantAdmin::class,
                (int) $request->user()->id,
            );
        } catch (\InvalidArgumentException) {
            return $this->errorResponse([], __('payment::app.manual-capture.approve-unavailable'), 409);
        }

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

        try {
            $result = $this->paymentService->rejectManualCapture(
                $payment,
                (string) $request->input('reason'),
                TenantAdmin::class,
                (int) $request->user()->id,
            );
        } catch (\InvalidArgumentException) {
            return $this->errorResponse([], __('payment::app.manual-capture.reject-unavailable'), 409);
        }

        return $this->successResponse(
            new PaymentResource($result),
            __('payment::app.manual-capture.rejected')
        );
    }
}
