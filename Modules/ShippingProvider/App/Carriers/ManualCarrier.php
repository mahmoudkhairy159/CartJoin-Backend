<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Carriers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\ShippingProvider\App\Contracts\CarrierInterface;
use Modules\ShippingProvider\App\Models\ShipmentLabel;

/**
 * Default carrier driver. Performs no live carrier API calls — rate quotes
 * are read from the tenant's stored provider_rate_quotes, labels are stored
 * from manual uploads, webhooks always pass signature verification, and
 * tracking events pass through with sensible defaults.
 *
 * Live drivers (DHL, FedEx, Aramex, ...) ship behind the same contract with
 * their own named container binding ("carrier.{code}") and replace these
 * behaviors with real API integration.
 */
class ManualCarrier implements CarrierInterface
{
    public function getRates(int $tenantId, int $providerId, array $address): array
    {
        return DB::table('provider_rate_quotes')
            ->where('tenant_id', $tenantId)
            ->where('provider_id', $providerId)
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderBy('amount')
            ->get()
            ->map(fn ($row) => [
                'provider_id' => (int) $row->provider_id,
                'amount' => (string) $row->amount,
                'currency_id' => (int) $row->currency_id,
                'expires_at' => $row->expires_at,
            ])
            ->all();
    }

    public function purchaseLabel(int $tenantId, int $shipmentId, int $providerId, array $payload): ShipmentLabel
    {
        // Manual path: the controller has already uploaded + created the
        // ShipmentLabel row through the repository; this method exists to
        // honor the contract for future live drivers and returns the row
        // as-is. Real drivers replace this with an API purchase.
        return ShipmentLabel::where('tenant_id', $tenantId)
            ->where('shipment_id', $shipmentId)
            ->where('provider_id', $providerId)
            ->latest('id')
            ->firstOrFail();
    }

    public function verifyWebhookSignature(Request $request, string $rawBody): bool
    {
        // Manual driver: signature is implicit (no real carrier to validate
        // against in MVP). Real drivers override with HMAC verification.
        return true;
    }

    public function normalizeTrackingEvent(array $payload): array
    {
        return [
            'status' => (string) ($payload['status'] ?? 'pending'),
            'description' => isset($payload['description']) ? (string) $payload['description'] : null,
            'occurred_at' => isset($payload['occurred_at']) ? (string) $payload['occurred_at'] : now()->toDateTimeString(),
        ];
    }
}
