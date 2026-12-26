<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\ShippingProvider\App\Contracts\CarrierInterface;
use Modules\ShippingProvider\App\Contracts\ShippingWebhookRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\ShippingWebhookServiceInterface;
use Modules\Shipping\App\Contracts\CarrierObservationInterface;
use Modules\Shipping\App\DTOs\VerifiedCarrierObservation;
use Modules\Shipping\App\Enums\ShipmentStatus;

final class ShippingWebhookService implements ShippingWebhookServiceInterface
{
    public function __construct(private readonly CarrierInterface $defaultCarrier, private readonly ShippingWebhookRepositoryInterface $repository,
        private readonly CarrierObservationInterface $observations) {}

    public function ingest(string $providerCode, string $rawBody, array $headers): array
    {
        $eventId = $headers['x-webhook-id'][0] ?? $headers['X-Webhook-Id'][0] ?? $headers['X-Webhook-ID'][0] ?? null;
        if (! is_string($eventId) || ! preg_match('/^[A-Za-z0-9_.:\-]{1,120}$/D', $eventId)) {
            return $this->result(422, 'webhook.id-missing');
        }
        $payload = json_decode($rawBody, true);
        $tenantId = $payload['tenant_id'] ?? null;
        $shipmentId = $payload['shipment_id'] ?? null;
        if (! is_array($payload) || ! is_int($tenantId) || ! is_int($shipmentId) || $tenantId <= 0 || $shipmentId <= 0) {
            return $this->result(422, 'webhook.tenant-missing');
        }
        $provider = $this->repository->provider($providerCode);
        if (! $provider) {
            return $this->result(422, 'carrier.unavailable');
        }
        $carrier = app()->bound('carrier.'.$providerCode) ? app('carrier.'.$providerCode) : $this->defaultCarrier;
        $verification = Request::create('/', 'POST', [], [], [], [], $rawBody);
        $verification->headers->add($headers);
        if (! $carrier->verifyWebhookSignature($verification, $rawBody)) {
            return $this->result(401, 'webhook.signature-invalid');
        }
        try {
            $event = $carrier->normalizeTrackingEvent($payload);
            if (! is_int($event['status']) || ! ShipmentStatus::tryFrom($event['status'])) {
                return $this->result(422, 'webhook-invalid');
            }
            Validator::make($event, ['occurred_at' => ['required', 'string', 'date',
                'regex:/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})?$/D']])->validate();
            $occurred = CarbonImmutable::parse($event['occurred_at'], 'UTC');
            if ($occurred->isFuture()) {
                return $this->result(422, 'webhook-invalid');
            }
            if ((isset($event['description']) && ! is_string($event['description']))
                || (isset($event['location']) && ! is_string($event['location']))) {
                return $this->result(422, 'webhook-invalid');
            }
            // Normalize only observation fields. An adapter cannot override the signed owner IDs.
            $event = ['status' => $event['status'], 'occurred_at' => $occurred->utc()->toDateTimeString(),
                'description' => isset($event['description']) ? mb_substr($event['description'], 0, 2000) : null,
                'location' => isset($event['location']) ? mb_substr($event['location'], 0, 255) : null];
        } catch (\Throwable) {
            return $this->result(422, 'webhook-invalid');
        }

        return DB::transaction(function () use ($tenantId, $shipmentId, $provider, $eventId, $rawBody, $event, $carrier, $verification): array {
            $this->repository->lockTenant($tenantId);
            // Credential rotation while waiting for the store lock revokes the old signature too.
            if (! $carrier->verifyWebhookSignature($verification, $rawBody)) {
                return $this->result(401, 'webhook.signature-invalid');
            }
            $shipment = $this->repository->shipment($tenantId, $shipmentId);
            if (! $shipment || ! $this->repository->hasProviderLabel($tenantId, $shipmentId, (int) $provider->id)) {
                return $this->result(404, 'tracking.not-found');
            }
            $key = hash('sha256', $eventId);
            $hash = hash('sha256', $rawBody);
            $receipt = $this->repository->receipt($tenantId, (int) $provider->id, $key);
            if ($receipt) {
                return $this->result((int) $receipt->shipment_id === $shipmentId && hash_equals($receipt->payload_hash, $hash) ? 200 : 409, (int) $receipt->shipment_id === $shipmentId && hash_equals($receipt->payload_hash, $hash) ? 'webhook.duplicate' : 'webhook-invalid');
            }
            $receipt = $this->repository->record($shipment, (int) $provider->id, $key, $hash, $event);
            $this->observations->recordCarrier(new VerifiedCarrierObservation(
                tenantId: $tenantId, shipmentId: $shipmentId, providerId: (int) $provider->id,
                receiptId: (int) $receipt->id, eventKey: $key, payloadHash: $hash,
                status: ShipmentStatus::from($event['status']), occurredAt: CarbonImmutable::parse($event['occurred_at'], 'UTC'),
                isTest: $provider->code === 'test',
                description: $event['description'], location: $event['location'],
            ));

            return $this->result(202, 'webhook.accepted');
        }, 3);
    }

    private function result(int $status, string $message): array
    {
        return ['status' => $status, 'message' => __('shippingprovider::app.'.$message)];
    }
}
