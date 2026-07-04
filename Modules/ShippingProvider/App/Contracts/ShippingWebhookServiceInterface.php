<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

interface ShippingWebhookServiceInterface
{
    /**
     * Ingest a carrier webhook payload.
     *
     * Verifies the signature via the resolved driver, deduplicates by the
     * idempotency key, then writes a normalized tracking event for the
     * shipment. The status code + message returned drive the controller's
     * response: 202 (accepted), 200 (duplicate replay), 401 (bad signature),
     * 422 (missing id / tenant_id), 503 (no driver bound).
     *
     * @return array{status: int, message: string}
     */
    public function ingest(string $providerCode, string $rawBody, array $headers): array;
}
