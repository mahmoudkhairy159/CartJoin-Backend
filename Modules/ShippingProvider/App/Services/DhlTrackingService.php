<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Modules\ShippingProvider\App\Carriers\DhlTrackingClient;
use Modules\ShippingProvider\App\Carriers\DhlTrackingPolicy;
use Modules\ShippingProvider\App\Contracts\DhlTrackingRepositoryInterface;
use Modules\ShippingProvider\App\Contracts\DhlTrackingServiceInterface;
use Modules\ShippingProvider\App\Exceptions\DhlTrackingException;

final readonly class DhlTrackingService implements DhlTrackingServiceInterface
{
    public function __construct(private DhlTrackingRepositoryInterface $tracking, private DhlTrackingClient $client) {}

    public function trackingForLabel(int $tenantId, int $shipmentId, int $labelId): array
    {
        if (! DhlTrackingPolicy::allows($tenantId)) {
            throw new DhlTrackingException(404, 'shippingprovider::dhl.disabled');
        }

        $label = $this->tracking->label($tenantId, $shipmentId, $labelId);
        $number = DhlTrackingPolicy::trackingNumber($label);
        if ($number === null) {
            throw new DhlTrackingException(404, 'shippingprovider::dhl.no-match');
        }
        $binding = $this->tracking->activeBinding($tenantId, (int) $label->provider_id);
        try {
            $key = $binding->decryptCredentials()['api_key'] ?? null;
        } catch (DecryptException) {
            throw new DhlTrackingException(503, 'shippingprovider::dhl.unavailable');
        }
        if (! is_string($key) || ! preg_match('/^[\x21-\x7e]{1,255}$/D', $key)) {
            throw new DhlTrackingException(404, 'shippingprovider::dhl.disabled');
        }

        if (! Cache::add('shipping:dhl-track:'.$tenantId.':'.$binding->id, true, 5)) {
            throw new DhlTrackingException(429, 'shippingprovider::dhl.rate-limited');
        }

        // Public tracking is informational. It never writes parcel, order, or payout evidence.
        return [
            'shipment_id' => $shipmentId,
            'label_id' => $labelId,
            'tracking_number' => $number,
            'source' => 'dhl_public_tracking',
            ...$this->client->express($number, $key),
        ];
    }
}
