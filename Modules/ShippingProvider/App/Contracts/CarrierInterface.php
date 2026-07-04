<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Contracts;

use Illuminate\Http\Request;
use Modules\ShippingProvider\App\Models\ShipmentLabel;

/**
 * Carrier adapter contract. One implementation per carrier (DHL, FedEx,
 * Aramex, ...) plus the default ManualCarrier which ships without any live
 * API. Drivers are resolved by the service layer through the
 * "carrier.{code}" named container binding, falling back to the default.
 */
interface CarrierInterface
{
    /**
     * Return live/manual rate quotes for a tenant + provider.
     *
     * @param  array{country?: string, region?: string, city?: ?string, postal_code?: ?string}  $address
     * @return array<int, array{provider_id: int, amount: string, currency_id: int, expires_at?: ?string}>
     */
    public function getRates(int $tenantId, int $providerId, array $address): array;

    /**
     * Purchase (or store, for the manual driver) a shipping label.
     *
     * @param  array  $payload  driver-specific input (label upload, service code, ...)
     */
    public function purchaseLabel(int $tenantId, int $shipmentId, int $providerId, array $payload): ShipmentLabel;

    /**
     * Verify a carrier webhook signature. The Manual driver always returns
     * true — real drivers enforce HMAC.
     */
    public function verifyWebhookSignature(Request $request, string $rawBody): bool;

    /**
     * Normalize a carrier webhook payload into the platform's tracking-event
     * shape. The Manual driver passes the payload through with sane defaults.
     *
     * @return array{status: string, description: ?string, occurred_at: ?string}
     */
    public function normalizeTrackingEvent(array $payload): array;
}
