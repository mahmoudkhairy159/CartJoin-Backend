<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Invoice\App\Http\Resources\User\Invoice\InvoiceResource;
use Modules\Order\App\Contracts\CheckoutServiceInterface;
use Modules\Order\App\Exceptions\CheckoutValidationException;
use Modules\Order\App\Http\Requests\User\Order\CheckoutRequest;

/**
 * 079-multi-vendor-checkout: this controller now exposes only `checkout()`.
 * The buyer has no direct Order surface at all (REQ-079-008) — `index()`,
 * `show()`, and `cancel()` are removed; the buyer's purchase surface is
 * exclusively `Modules/Invoice`'s user endpoints (`GET /invoices`,
 * `GET /invoices/{id}`, `GET /invoices/{id}/pdf`), and order cancellation
 * moved to `POST /invoices/{invoice}/orders/{order}/cancel` on the Invoice
 * module (see contracts/endpoints.md).
 */
class OrderController
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly CheckoutServiceInterface $checkoutService,
    ) {}

    /**
     * Execute checkout (vendor-split order creation + umbrella invoice
     * issuance + payment initiation, all atomic).
     */
    public function checkout(CheckoutRequest $request): JsonResponse
    {
        $userId = (int) auth('user-api')->id();
        $tenantId = (int) app(TenantContextInterface::class)->id();
        $idempotencyKey = $request->header('Idempotency-Key', '');

        if (empty($idempotencyKey)) {
            return $this->errorResponse(
                ['idempotency_key' => 'Idempotency-Key header is required.'],
                'Idempotency-Key header is required.',
                422,
            );
        }

        try {
            $invoice = $this->checkoutService->checkout(
                $userId,
                $tenantId,
                $idempotencyKey,
                $request->validated(),
            );

            // If this is a replay (idempotency hit), return 200; otherwise 201
            $statusCode = $invoice->wasRecentlyCreated ? 201 : 200;

            return $this->successResponse(
                new InvoiceResource($invoice),
                __('order::app.orders.checkout-success'),
                $statusCode,
            );
        } catch (CheckoutValidationException $e) {
            return $this->errorResponse(
                $e->errors,
                $e->getMessage(),
                $e->getCode(),
            );
        } catch (FeatureUnavailableException $e) {
            // The invoice + orders WERE created and persist (module doc §8
            // step 8) — only payment initiation was unavailable. 503 rather
            // than 201 so the client never reads "checkout-success" for a
            // checkout that never started a payment.
            return $this->errorResponse(
                ['payment' => $e->getMessage()],
                $e->getMessage(),
                503,
            );
        }
    }
}
