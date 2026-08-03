<?php

declare(strict_types=1);

namespace Modules\Payment\App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Payment\App\Contracts\PaymentServiceInterface;

class PaymentWebhookController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        protected readonly PaymentServiceInterface $paymentService,
    ) {
        // No auth middleware — the gateway HMAC signature is the trust boundary,
        // not a JWT. Mirrors ShippingProvider's ShippingWebhookController.
    }

    /**
     * Gateway webhook ingestion entry point.
     *
     * The {provider} route parameter is the provider code (e.g. "paymob").
     * The service resolves the driver, verifies the signature, dedupes by
     * "{provider}:{provider_event_id}", and writes a normalized event +
     * state transition.
     *
     * POST /api/webhooks/payments/{provider}
     */
    public function store(Request $request, string $provider): JsonResponse
    {
        if (empty($request->json()->all())) {
            return $this->errorResponse(
                [],
                __('payment::app.webhook.empty-payload'),
                422
            );
        }

        // The whole Request is handed over, not a decoded payload: the
        // signature lives in headers/query parameters, and re-encoding the
        // body would change the exact bytes the HMAC was computed over.
        $accepted = $this->paymentService->handleWebhook($provider, $request);

        if (! $accepted) {
            // An unverifiable payload is rejected, never acked. Acking it
            // would hide a forgery attempt behind a success response and
            // leave no signal that the endpoint is being probed.
            return $this->errorResponse(
                [],
                __('payment::app.webhook.rejected'),
                400
            );
        }

        // 200 covers processed, idempotent replay, and quarantined-orphan —
        // all cases where the provider should stop retrying.
        return $this->messageResponse(
            __('payment::app.webhook.received'),
            true,
            200
        );
    }
}
