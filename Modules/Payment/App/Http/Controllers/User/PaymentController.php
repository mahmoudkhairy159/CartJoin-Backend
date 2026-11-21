<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Support\PerPage;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Contracts\TestPaymentServiceInterface;
use Modules\Payment\App\Http\Requests\Api\Payment\InitiateOrderPaymentRequest;
use Modules\Payment\App\Http\Requests\Api\Payment\ResumeInvoicePaymentRequest;
use Modules\Payment\App\Http\Requests\Api\Payment\SimulatePaymentRequest;
use Modules\Payment\App\Http\Requests\Api\Payment\UploadPaymentProofRequest;
use Modules\Payment\App\Http\Resources\Api\Payment\InvoicePaymentStatusResource;
use Modules\Payment\App\Http\Resources\Api\Payment\PaymentCollection;
use Modules\Payment\App\Http\Resources\Api\Payment\PaymentResource;

class PaymentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly PaymentServiceInterface $paymentService,
    ) {
        Auth::setDefaultDriver('user-api');
    }

    protected function userId(): int
    {
        return (int) Auth::guard('user-api')->id();
    }

    /** The global buyer and validated request storefront are separate identities. */
    protected function tenantId(Request $request): int
    {
        return (int) app(TenantContextInterface::class)->id();
    }

    /**
     * List the authenticated customer's own payments.
     *
     * Scoping is by order ownership, not just tenant — a tenant-only filter
     * returns every other shopper's payments in the same storefront.
     */
    public function index(Request $request): JsonResponse
    {
        $paginator = $this->paymentService->listPaymentsForUser(
            $this->tenantId($request),
            $this->userId(),
            $request->query(),
            PerPage::cap($request->get('per_page')),
        );

        return $this->successResponse(new PaymentCollection($paginator));
    }

    /**
     * Display one of the customer's own payments (404 for anyone else's).
     */
    public function show(int $payment): JsonResponse
    {
        return $this->successResponse(
            new PaymentResource(
                $this->paymentService->getPaymentForUser($payment, $this->userId())
            )
        );
    }

    /**
     * List the payment methods the current tenant has enabled.
     *
     * GET /api/user/v1/payment/methods
     */
    public function methods(Request $request): JsonResponse
    {
        $gateways = $this->paymentService->getActiveMethods($this->tenantId($request));
        if ($request->attributes->has('guest.shopping')) {
            $gateways = $gateways->filter(fn ($gateway) => $gateway->provider->value === 'cod');
        }

        return $this->successResponse(
            $gateways->map(fn ($gateway) => [
                'provider' => $gateway->provider->value,
                'label' => $gateway->label,
                'sort_order' => $gateway->sort_order,
                'hosted_methods' => $gateway->getAttribute('hosted_methods') ?? [],
                'is_test_adapter' => (bool) $gateway->getAttribute('is_test_adapter'),
            ])->values()
        );
    }

    /**
     * Start (or restart) payment for one of the customer's own orders using a
     * chosen method.
     *
     * POST /api/user/v1/orders/{order}/pay
     */
    public function pay(InitiateOrderPaymentRequest $request, int $order): JsonResponse
    {
        $result = $this->paymentService->initiateForCustomerOrder(
            $order,
            $this->tenantId($request),
            $this->userId(),
            $request->input('payment_gateway'),
        );

        return $this->successResponse([
            'status' => $result->status,
            'redirect_url' => $result->redirectUrl,
            'gateway_reference' => $result->gatewayReference,
            'is_test' => $result->isTest,
            'payment_id' => $result->paymentId,
            'proof_expires_at' => $result->proofExpiresAt,
        ], __('payment::app.payment.initiated'));
    }

    public function paymentAction(Request $request, int $invoice): JsonResponse
    {
        return $this->successResponse($this->paymentService->customerInvoicePaymentAction(
            $invoice,
            $this->tenantId($request),
            $this->userId(),
        ));
    }

    /**
     * BE-3: lightweight polling payload for the payment-return page. Owner
     * only (404 otherwise); when the latest online attempt is still pending
     * and older than 30 seconds, one throttled provider inquiry runs before
     * answering. Same method serves the guest surface — the guest capability
     * middleware has already authenticated the guest session.
     */
    public function paymentStatus(Request $request, int $invoice): JsonResponse
    {
        return $this->successResponse(new InvoicePaymentStatusResource(
            $this->paymentService->invoicePaymentStatus(
                $invoice,
                $this->tenantId($request),
                $this->userId(),
            )
        ));
    }

    public function resumeInvoice(ResumeInvoicePaymentRequest $request, int $invoice): JsonResponse
    {
        return $this->successResponse($this->paymentService->resumeCustomerInvoicePayment(
            $invoice,
            $this->tenantId($request),
            $this->userId(),
            $request->validated('provider'),
        ));
    }

    public function simulate(
        SimulatePaymentRequest $request,
        int $payment,
        TestPaymentServiceInterface $simulator,
    ): JsonResponse {
        return $this->successResponse(new PaymentResource($simulator->simulate(
            $payment, $this->userId(), $request->validated('event_id'), $request->validated('outcome'),
        )));
    }

    /**
     * Local test adapter only: confirm/decline one already-dispatched
     * CJTEST-REFUND- leg on this payment through Payment's durable webhook
     * pipeline. Dev/test environments only — 404 elsewhere.
     *
     * POST /api/user/v1/payments/{payment}/refunds/{refund}/refund-simulate
     */
    public function refundSimulate(
        SimulatePaymentRequest $request,
        int $payment,
        int $refund,
        TestPaymentServiceInterface $simulator,
    ): JsonResponse {
        return $this->successResponse($simulator->simulateRefund(
            $payment, $refund, $this->userId(), $request->validated('event_id'), $request->validated('outcome'),
        ));
    }

    /**
     * Upload proof of payment (bank transfer only).
     *
     * POST /api/user/v1/payments/{payment}/proof
     */
    public function proof(UploadPaymentProofRequest $request, int $payment): JsonResponse
    {
        $result = $this->paymentService->uploadProof(
            $payment,
            $this->userId(),
            $request->proofFile(),
        );

        return $this->successResponse(
            new PaymentResource($result),
            __('payment::app.payment-proof.upload-success')
        );
    }
}
