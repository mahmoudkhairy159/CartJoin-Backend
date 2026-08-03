<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\Carriers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Shipping\App\Enums\ShipmentStatus;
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

    /**
     * Normalize a carrier webhook payload into the platform's tracking-event
     * shape. `status` is returned as a ShipmentStatus enum *value* (int), not a
     * string slug — Shipping's ShipmentEvent.status and Shipment.status columns
     * are tinyInt-backed enum casts (047-shipping-audit), so a string slug
     * would raise an uncaught TypeError on assignment. A numeric payload status
     * is validated against the enum; a slug is mapped; an unrecognized value
     * falls back to PENDING. Real drivers override with carrier-specific
     * mapping but must still return an int ShipmentStatus value here.
     *
     * @return array{status: int, description: ?string, occurred_at: string}
     */
    public function normalizeTrackingEvent(array $payload): array
    {
        return [
            'status' => $this->resolveStatus($payload['status'] ?? null),
            'description' => isset($payload['description']) ? (string) $payload['description'] : null,
            'occurred_at' => isset($payload['occurred_at']) ? (string) $payload['occurred_at'] : now()->toDateTimeString(),
        ];
    }

    /**
     * Map of lowercased carrier status slugs → ShipmentStatus int values.
     * The carrier owns its webhook payload shape; this keeps the slug mapping
     * local rather than reaching into the Shipping module's enum internals.
     */
    protected const STATUS_SLUGS = [
        'pending' => 1,
        'picked' => 2,
        'packed' => 3,
        'dispatched' => 4,
        'shipped' => 4,
        'in_transit' => 5,
        'in transit' => 5,
        'transit' => 5,
        'delivered' => 6,
        'returned' => 7,
        'return' => 7,
    ];

    /**
     * Resolve a raw webhook status (numeric enum value, slug, or null) to a
     * valid ShipmentStatus int value. Unknown values default to PENDING so a
     * malformed payload never crashes the ingest path.
     */
    protected function resolveStatus(mixed $raw): int
    {
        if ($raw === null) {
            return ShipmentStatus::PENDING->value;
        }

        if (is_int($raw) && in_array($raw, ShipmentStatus::values(), true)) {
            return $raw;
        }

        if (is_numeric($raw)) {
            $int = (int) $raw;
            if (in_array($int, ShipmentStatus::values(), true)) {
                return $int;
            }
        }

        if (is_string($raw)) {
            $key = strtolower(trim($raw));
            if (isset(self::STATUS_SLUGS[$key])) {
                return self::STATUS_SLUGS[$key];
            }
        }

        return ShipmentStatus::PENDING->value;
    }
}
