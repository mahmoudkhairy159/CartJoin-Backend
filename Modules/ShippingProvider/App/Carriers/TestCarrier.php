<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Carriers;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\ShippingProvider\App\Contracts\TestCarrierRepositoryInterface;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\Shipping\App\Enums\ShipmentStatus;

final class TestCarrier extends ManualCarrier
{
    public function __construct(private readonly TestCarrierRepositoryInterface $repository) {}

    private function available(): bool
    {
        return app()->environment(['local', 'testing']) && (bool) config('shippingprovider.test_adapter_enabled');
    }

    private function guard(): void
    {
        if (! $this->available()) {
            throw ValidationException::withMessages(['provider_id' => __('shippingprovider::app.test-unavailable')]);
        }
    }

    public function getRates(int $tenantId, int $providerId, array $address): array
    {
        $this->guard();
        if (! $this->repository->binding($tenantId, $providerId)) {
            throw new ModelNotFoundException;
        }

        return array_map(fn ($quote) => [...$quote, 'is_test' => true], parent::getRates($tenantId, $providerId, $address));
    }

    public function purchaseLabel(int $tenantId, int $shipmentId, int $providerId, array $payload): ShipmentLabel
    {
        $this->guard();
        if (! $this->repository->binding($tenantId, $providerId)) {
            throw new ModelNotFoundException;
        }
        $this->repository->shipment($tenantId, $shipmentId);
        $tracking = 'CJ-TEST-'.strtoupper(substr(hash('sha256', $tenantId.':'.$shipmentId.':'.$providerId), 0, 18));
        $path = 'shipping-test-labels/'.$tenantId.'/'.$shipmentId.'/'.$providerId.'.pdf';
        if (! Storage::disk('local')->exists($path)) {
            $pdf = Pdf::loadHTML('<html><body><h1>TEST LABEL</h1><p>NOT VALID FOR SHIPPING</p><p>'.$tracking.'</p><p>No carrier booking or real charge occurred.</p></body></html>')->setPaper('a6')->setOption('isRemoteEnabled', false)->output();
            if (! Storage::disk('local')->put($path, $pdf)) {
                throw new \RuntimeException('Unable to store the test label.');
            }
        }

        return new ShipmentLabel(['tenant_id' => $tenantId, 'shipment_id' => $shipmentId, 'provider_id' => $providerId, 'label_path' => $path, 'tracking_number' => $tracking]);
    }

    public function normalizeTrackingEvent(array $payload): array
    {
        if (! isset($payload['occurred_at']) || ! is_string($payload['occurred_at']) || trim($payload['occurred_at']) === '') {
            throw new \InvalidArgumentException('A test callback must supply the actual observation time.');
        }
        $raw = $payload['status'] ?? null;
        if ((! (is_int($raw) || (is_string($raw) && preg_match('/^[1-7]$/D', $raw))) || ! ShipmentStatus::tryFrom((int) $raw)) && (! is_string($raw) || ! isset(self::STATUS_SLUGS[strtolower(trim($raw))]))) {
            throw new \InvalidArgumentException('Unknown test carrier status.');
        }

        return parent::normalizeTrackingEvent($payload);
    }

    public function verifyWebhookSignature(Request $request, string $rawBody): bool
    {
        if (! $this->available()) {
            return false;
        }
        $payload = json_decode($rawBody, true);
        $tenantId = (int) ($payload['tenant_id'] ?? 0);
        $providerId = $this->repository->providerId();
        if (! $tenantId || ! $providerId) {
            return false;
        }
        $binding = $this->repository->binding($tenantId, $providerId, false);
        $secret = (string) ($binding?->decryptCredentials()['test_webhook_secret'] ?? '');
        $signature = (string) $request->header('X-Test-Signature', '');
        $id = (string) $request->header('X-Webhook-ID', '');

        return strlen($secret) >= 32 && $signature !== '' && $id !== '' && hash_equals(hash_hmac('sha256', $id."\n".$rawBody, $secret), $signature);
    }
}
