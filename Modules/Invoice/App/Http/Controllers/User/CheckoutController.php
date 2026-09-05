<?php

declare(strict_types=1);

namespace Modules\Order\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Invoice\App\Http\Resources\User\Invoice\InvoiceResource;
use Modules\Order\App\Contracts\CheckoutServiceInterface;
use Modules\Order\App\DTOs\PaymentInitiationResult;
use Modules\Order\App\Exceptions\CheckoutPaymentException;
use Modules\Order\App\Exceptions\CheckoutValidationException;
use Modules\Order\App\Http\Requests\User\Order\CheckoutRequest;

/**
 * 079-multi-vendor-checkout: this controller exposes only `checkout()`.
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
     * Execute checkout: vendor-split order creation + umbrella invoice
     * issuance (atomic), then payment initiation against the invoice.
     *
     * Responses:
     *  - 201 fresh checkout / 200 idempotent replay, with
     *    `data = {invoice, payment|null}`;
     *  - 422 validation problem (nothing persisted), or payment initiation
     *    failure AFTER the invoice was committed (`errors.invoice_id` tells
     *    the client which invoice to retry via the pay endpoint);
     *  - 503 the Payment port is not installed — invoice + orders persist
     *    in `pending`, but no payment was started.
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
            $result = $this->checkoutService->checkout(
                $userId,
                $tenantId,
                $idempotencyKey,
                $request->validated(),
            );
        } catch (CheckoutValidationException $e) {
            return $this->errorResponse(
                $e->errors,
                $e->getMessage(),
                $e->getCode(),
            );
        } catch (CheckoutPaymentException $e) {
            // The invoice + orders are committed; only the gateway step
            // failed (no gateway configured, unknown provider, ...). The
            // buyer retries payment against the returned invoice id.
            return $this->errorResponse(
                ['payment' => $e->getMessage(), 'invoice_id' => $e->invoice->id],
                $e->getMessage(),
                422,
            );
        } catch (FeatureUnavailableException $e) {
            return $this->errorResponse(
                ['payment' => $e->getMessage()],
                $e->getMessage(),
                503,
            );
        }

        if ($result->paymentUnavailable) {
            // The invoice + orders WERE created and persist (module doc §8
            // step 8) — only payment initiation was unavailable. 503 rather
            // than 201 so the client never reads "checkout-success" for a
            // checkout that never started a payment.
            $message = __('order::app.orders.payment-unavailable');

            return $this->errorResponse(
                ['payment' => $message, 'invoice_id' => $result->invoice->id],
                $message,
                503,
            );
        }

        return $this->successResponse(
            [
                'invoice' => new InvoiceResource($result->invoice),
                'payment' => $this->paymentPayload($result->payment),
            ],
            __('order::app.orders.checkout-success'),
            $result->created ? 201 : 200,
        );
    }

    /**
     * @return array{status: string, redirect_url: ?string, gateway_reference: ?string}|null
     */
    protected function paymentPayload(?PaymentInitiationResult $payment): ?array
    {
        if ($payment === null) {
            return null;
        }

        return [
            'status' => $payment->status,
            'redirect_url' => $payment->redirectUrl,
            'gateway_reference' => $payment->gatewayReference,
        ];
    }
}
