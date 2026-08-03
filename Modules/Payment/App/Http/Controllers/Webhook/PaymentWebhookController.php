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
        $rawBody = $request->getContent() ?: '';
        $payload = $request->json()->all();

        if (empty($payload)) {
            return $this->errorResponse(
                [],
                __('payment::app.webhook.empty-payload'),
                422
            );
        }

        $this->paymentService->handleWebhook($provider, $payload, $rawBody);

        // Always 200 — providers expect an ack, even on signature failure
        // (which the service logs but does not throw on). Idempotent replays
        // and orphan events are silently accepted to prevent provider retries.
        return $this->messageResponse(
            __('payment::app.webhook.received'),
            true,
            200
        );
    }
}
