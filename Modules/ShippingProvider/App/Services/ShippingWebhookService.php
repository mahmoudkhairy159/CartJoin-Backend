<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Shipping\App\Models\Shipment;
use Modules\Shipping\App\Models\ShipmentEvent;
use Modules\ShippingProvider\App\Contracts\CarrierInterface;
use Modules\ShippingProvider\App\Contracts\ShippingWebhookServiceInterface;
use Modules\ShippingProvider\App\Models\ShippingProvider;

class ShippingWebhookService implements ShippingWebhookServiceInterface
{
    public function __construct(
        private readonly CarrierInterface $defaultCarrier,
    ) {}

    /**
     * {@inheritDoc}
     *
     * The trust boundary on this surface is the carrier signature (verified
     * by the resolved driver), NOT a JWT. The tenant_id is therefore taken
     * from the signed body — see research.md R6 for why this preserves
     * Principle I.
     */
    public function ingest(string $providerCode, string $rawBody, array $headers): array
    {
        $idempotencyKey = $headers['x-webhook-id'][0] ?? $headers['X-Webhook-Id'][0] ?? null;
        if (! $idempotencyKey) {
            return [
                'status' => 422,
                'message' => __('shippingprovider::app.webhook.id-missing'),
            ];
        }

        $cacheKey = $this->dedupeKey($providerCode, $idempotencyKey);
        if (Cache::has($cacheKey)) {
            return [
                'status' => 200,
                'message' => __('shippingprovider::app.webhook.duplicate'),
            ];
        }

        $payload = json_decode($rawBody, true) ?: [];
        $tenantId = $payload['tenant_id'] ?? null;
        $shipmentId = $payload['shipment_id'] ?? null;

        if (! $tenantId || ! $shipmentId) {
            return [
                'status' => 422,
                'message' => __('shippingprovider::app.webhook.tenant-missing'),
            ];
        }

        $carrier = $this->resolveCarrier($providerCode);
        if (! $carrier) {
            return [
                'status' => 422,
                'message' => __('shippingprovider::app.carrier.unavailable'),
            ];
        }

        $request = request();
        if (! $carrier->verifyWebhookSignature($request, $rawBody)) {
            return [
                'status' => 401,
                'message' => __('shippingprovider::app.webhook.signature-invalid'),
            ];
        }

        // Principle I: the shipment must belong to the tenant declared in the
        // signed payload. If not, we 404 (no enumeration).
        $shipment = Shipment::query()
            ->where('id', $shipmentId)
            ->where('tenant_id', $tenantId)
            ->first();

        if (! $shipment) {
            return [
                'status' => 404,
                'message' => __('shippingprovider::app.tracking.not-found'),
            ];
        }

        $normalized = $carrier->normalizeTrackingEvent($payload);

        DB::transaction(function () use ($shipment, $tenantId, $normalized) {
            ShipmentEvent::create([
                'shipment_id' => $shipment->id,
                'tenant_id' => $tenantId,
                'status' => $normalized['status'],
                'description' => $normalized['description'],
                'occurred_at' => $normalized['occurred_at'],
            ]);

            // Sync the parent shipment status so tracking reads stay consistent.
            $shipment->update(['status' => $normalized['status']]);
        });

        $ttl = (int) config('shippingprovider.webhook_id_ttl', 24 * 60 * 60);
        Cache::put($cacheKey, true, $ttl);

        Log::info('shipping-provider webhook ingested', [
            'provider' => $providerCode,
            'tenant_id' => $tenantId,
            'shipment_id' => $shipmentId,
            'status' => $normalized['status'],
        ]);

        return [
            'status' => 202,
            'message' => __('shippingprovider::app.webhook.accepted'),
        ];
    }

    /**
     * Resolve the carrier driver by provider code. Named container binding
     * "carrier.{code}" wins; falls back to the default CarrierInterface
     * binding (ManualCarrier in MVP).
     */
    protected function resolveCarrier(string $providerCode): ?CarrierInterface
    {
        // Verify the code corresponds to a known provider — guards against
        // arbitrary route probes.
        $exists = ShippingProvider::where('code', $providerCode)->exists();
        if (! $exists) {
            return null;
        }

        $namedBinding = "carrier.{$providerCode}";
        if (app()->bound($namedBinding)) {
            return app($namedBinding);
        }

        return $this->defaultCarrier;
    }

    protected function dedupeKey(string $providerCode, string $idempotencyKey): string
    {
        $prefix = (string) config('shippingprovider.cache_prefix', 'shippingprovider:');

        return "{$prefix}webhook:{$providerCode}:{$idempotencyKey}";
    }
}
