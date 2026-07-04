<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponseTrait;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\ShippingProvider\App\Contracts\ShippingWebhookServiceInterface;

class ShippingWebhookController extends Controller
{
    use ApiResponseTrait;

    public function __construct(
        private readonly ShippingWebhookServiceInterface $webhookService,
    ) {
        // No guard middleware — the carrier signature is the trust boundary.
    }

    /**
     * Carrier webhook ingestion entry point. The {provider} route parameter
     * is the provider `code` (e.g. "manual", "aramex"); the service resolves
     * the right driver, verifies the signature, dedupes by X-Webhook-Id,
     * and writes a normalized tracking event.
     */
    public function store(Request $request, string $provider): JsonResponse
    {
        $rawBody = $request->getContent() ?: '';
        $headers = $request->headers->all();

        $result = $this->webhookService->ingest($provider, $rawBody, $headers);

        $status = $result['status'];
        $message = $result['message'];

        if ($status >= 400) {
            return $this->errorResponse([], $message, $status);
        }

        return $this->messageResponse($message, true, $status);
    }
}
