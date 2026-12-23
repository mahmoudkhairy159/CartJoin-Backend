<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Http\Controllers\User;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Modules\Cart\App\Exceptions\FeatureUnavailableException;
use Modules\Cart\App\Models\GuestShoppingSession;
use Modules\FlashSale\App\Exceptions\FlashSaleCapacityUnavailable;
use Modules\Invoice\App\Contracts\CheckoutServiceInterface;
use Modules\Invoice\App\Contracts\OrderDraftServiceInterface;
use Modules\Invoice\App\DTOs\PaymentInitiationResult;
use Modules\Invoice\App\Exceptions\CheckoutPaymentException;
use Modules\Invoice\App\Exceptions\CheckoutValidationException;
use Modules\Invoice\App\Http\Requests\User\Checkout\CheckoutRequest;
use Modules\Invoice\App\Http\Requests\User\Checkout\ConfirmOrderDraftRequest;
use Modules\Invoice\App\Http\Requests\User\Checkout\QuoteOrderDraftRequest;
use Modules\Invoice\App\Http\Resources\User\Invoice\InvoiceResource;
use Modules\Settings\App\Contracts\FeatureReleaseOperationsInterface;

/**
 * Buyer-facing checkout entry point.
 *
 * 079-multi-vendor-checkout established that one checkout produces N
 * vendor-split `Order` rows under one umbrella `Invoice`, and that the buyer
 * has no direct Order surface at all (REQ-079-008): their purchase surface is
 * exclusively this module's user endpoints (`GET /invoices`,
 * `GET /invoices/{id}`, `GET /invoices/{id}/pdf`), with order cancellation at
 * `POST /invoices/{invoice}/orders/{order}/cancel`.
 *
 * This controller (formerly `Modules\Order\...\User\OrderController`) now
 * lives here because checkout's unit of work is the invoice, not the order —
 * it returns an `InvoiceResource`, initiates payment against the invoice, and
 * reports failures by invoice id. Modules/Order retains only the
 * post-checkout order lifecycle.
 */
class CheckoutController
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

        if (trim($idempotencyKey) === '') {
            $message = __('invoice::app.checkout.idempotency-key-required');

            // Same `{field: [messages]}` shape as FormRequest failures.
            return $this->errorResponse(
                ['idempotency_key' => [$message]],
                $message,
                422,
            );
        }

        // The key lands in invoices.idempotency_key (varchar 255). Anything
        // longer used to sail past this check and die on insert with a 500
        // after orders had been created (BE-1) — reject it here with the
        // project's 422 envelope instead.
        if (mb_strlen($idempotencyKey) > 255) {
            $message = __('invoice::app.checkout.idempotency-key-too-long');

            return $this->errorResponse(
                ['idempotency_key' => [$message]],
                $message,
                422,
            );
        }

        $input = $request->validated();
        if (! isset($input['checkout_id'], $input['purchase_cycle'], $input['basket_version'],
            $input['quote_revision'], $input['tender_revision'], $input['quoted_external_payment_due'])
            || ! array_key_exists('wallet_hold_public_id', $input)) {
            return $this->errorResponse(['code' => 'checkout_refresh_required'], __('invoice::app.checkout.recover'), 409);
        }

        return $this->checkoutResponse(fn () => $this->checkoutService->checkout(
            $userId, $tenantId, $idempotencyKey, $input, $this->guestSession($request),
        ));
    }

    protected function guestSession(CheckoutRequest $request): ?GuestShoppingSession
    {
        return null;
    }

    public function showDraft(string $draft, OrderDraftServiceInterface $drafts, TenantContextInterface $context): JsonResponse
    {
        return $this->successResponse($drafts->showForBuyer((int) $context->id(), (int) auth('user-api')->id(), $draft));
    }

    public function quoteDraft(QuoteOrderDraftRequest $request, string $draft, OrderDraftServiceInterface $drafts, TenantContextInterface $context): JsonResponse
    {
        try {
            return $this->successResponse($drafts->quoteForBuyer((int) $context->id(), (int) auth('user-api')->id(), $draft, $request->validated()));
        } catch (CheckoutValidationException $error) {
            return $this->errorResponse($error->errors, $error->getMessage(), $error->getCode());
        }
    }

    public function confirmDraft(ConfirmOrderDraftRequest $request, string $draft, OrderDraftServiceInterface $drafts, TenantContextInterface $context): JsonResponse
    {
        return $this->checkoutResponse(fn () => $drafts->confirm((int) $context->id(), (int) auth('user-api')->id(), $draft, $request->validated()));
    }

    private function checkoutResponse(callable $place): JsonResponse
    {
        try {
            $result = $place();
        } catch (CheckoutValidationException $e) {
            if (! empty($e->errors['flash_sale'])) {
                app(FeatureReleaseOperationsInterface::class)
                    ->recordFlashCheckoutConflict($e->getPrevious() instanceof FlashSaleCapacityUnavailable);
            }
            $response = $this->errorResponse(
                $e->errors,
                $e->getMessage(),
                $e->getCode(),
            );
            if ($e->quote !== null) {
                $response->setData([...$response->getData(true), 'quote' => $e->quote]);
            }

            return $response;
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
            $message = __('invoice::app.checkout.payment-unavailable');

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
            __('invoice::app.checkout.success'),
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
            'is_test' => $payment->isTest,
            'payment_id' => $payment->paymentId,
            'proof_expires_at' => $payment->proofExpiresAt,
        ];
    }
}
