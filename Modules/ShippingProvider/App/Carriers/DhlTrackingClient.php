<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Carriers;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Modules\ShippingProvider\App\Exceptions\DhlTrackingException;

final class DhlTrackingClient
{
    private const string ENDPOINT = 'https://api-eu.dhl.com/track/shipments';

    /** @return array{status: string, occurred_at: ?string} */
    public function express(string $trackingNumber, #[\SensitiveParameter] string $key): array
    {
        try {
            $response = Http::acceptJson()->withHeader('DHL-API-Key', $key)
                ->withoutRedirecting()->connectTimeout(3)->timeout(6)
                ->get(self::ENDPOINT, ['trackingNumber' => $trackingNumber, 'service' => 'express']);
        } catch (ConnectionException) {
            throw new DhlTrackingException(503, 'shippingprovider::dhl.unavailable');
        }

        if ($response->status() === 429) {
            throw new DhlTrackingException(429, 'shippingprovider::dhl.rate-limited');
        }
        if ($response->status() === 404) {
            throw new DhlTrackingException(404, 'shippingprovider::dhl.no-match');
        }
        if (! $response->successful()) {
            throw new DhlTrackingException(503, 'shippingprovider::dhl.unavailable');
        }

        $shipments = $response->json('shipments');
        if (! is_array($shipments)) {
            throw new DhlTrackingException(503, 'shippingprovider::dhl.unavailable');
        }
        $matches = array_values(array_filter($shipments, static fn ($shipment) => is_array($shipment)
            && ($shipment['service'] ?? null) === 'express' && is_string($shipment['id'] ?? null)
            && strtoupper($shipment['id']) === $trackingNumber));
        if (count($matches) !== 1 || ! is_string($matches[0]['status']['statusCode'] ?? null)) {
            throw new DhlTrackingException(404, 'shippingprovider::dhl.no-match');
        }

        $status = $matches[0]['status'];

        return [
            'status' => match ($status['statusCode']) {
                'pre-transit' => 'pre_transit',
                'transit' => 'in_transit',
                'delivered' => 'delivered',
                'failure' => 'exception',
                default => 'unknown',
            },
            'occurred_at' => $this->normalizeTime($status['timestamp'] ?? null),
        ];
    }

    private function normalizeTime(mixed $timestamp): ?string
    {
        // Some DHL feeds omit the offset. Do not assign those events a guessed timezone.
        if (! is_string($timestamp) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-](?:[01]\d|2[0-3]):[0-5]\d)$/D', $timestamp)) {
            return null;
        }
        $parts = date_parse($timestamp);
        if ($parts['warning_count'] > 0 || $parts['error_count'] > 0) {
            return null;
        }

        return CarbonImmutable::parse($timestamp)->utc()->toIso8601String();
    }
}
