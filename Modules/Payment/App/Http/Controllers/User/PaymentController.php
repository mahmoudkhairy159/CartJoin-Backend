<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Modules\Payment\App\Contracts\PaymentServiceInterface;
use Modules\Payment\App\Http\Requests\Api\Payment\InitiateOrderPaymentRequest;
use Modules\Payment\App\Http\Requests\Api\Payment\UploadPaymentProofRequest;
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

    /**
     * A customer belongs to exactly one tenant, so the authenticated record is
     * the authoritative source. The X-Tenant-ID header is only a fallback for
     * a not-yet-migrated caller, and is never allowed to override the claim —
     * otherwise `methods()` would disclose another store's enabled gateways.
     */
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
            (int) $request->get('per_page', 15),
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
        ], __('payment::app.payment.initiated'));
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
