<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Controllers\User;

use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Payment\App\Http\Requests\Api\Payment\UploadPaymentProofRequest;
use Modules\Payment\App\Models\Payment;
use Modules\Payment\App\Services\PaymentService;

class PaymentController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected PaymentService $paymentService,
    ) {}

    /**
     * Display a listing of the user's payments.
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
     * Upload proof of payment (bank transfer only).
     *
     * POST /api/user/v1/payments/{payment}/proof
     */
    public function proof(UploadPaymentProofRequest $request, Payment $payment): JsonResponse
    {
        $userId = (int) $request->user()->id;

        $result = $this->paymentService->uploadProof(
            $payment->id,
            $userId,
            $request->proofFile(),
        );

        return $this->successResponse($result, __('payment::app.payment-proof.upload-success'));
    }
}
