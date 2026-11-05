<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\App\resources\Admin\ShippingProvider;

use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\MissingValue;
use Illuminate\Support\Carbon;
use Modules\ShippingProvider\App\Models\ProviderRateQuote;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;

/**
 * Platform-admin registry resource.
 *
 * The 8 base keys are emitted unconditionally — the list endpoint relies on
 * exactly that shape. Everything else is `whenLoaded` / `whenCounted` and is
 * only present on the detail endpoint, so the list payload is unchanged.
 *
 * SECURITY — three things are deliberately NOT serialized here:
 *   - TenantShippingProvider::credentials (encrypted, write-only; only the
 *     derived `has_credentials` boolean and an aggregate count are exposed,
 *     and decryptCredentials() is never called from a resource).
 *   - ShipmentLabel::label_path / label_url — a tenant-owned document that
 *     already has a home on the tenant surface; the platform registry has no
 *     business handing out label files.
 *   - ProviderRateQuote::metadata — free-form carrier JSON that can carry
 *     carrier account identifiers.
 */
class ShippingProviderResource extends JsonResource
{
    public function toArray($request): array
    {
        return array_merge([
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->name,
            'status' => (int) $this->status,
            'supports_labels' => (int) $this->supports_labels,
            'supports_tracking' => (int) $this->supports_tracking,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ], $this->detailPayload());
    }

    /**
     * Keys that exist only when the detail endpoint loaded the aggregates.
     */
    protected function detailPayload(): array
    {
        $payload = [
            'tenant_bindings_count' => $this->whenCounted('tenantBindings'),
            'active_tenant_bindings_count' => $this->whenHas('active_tenant_bindings_count', fn () => (int) $this->active_tenant_bindings_count),
            'credentialed_tenant_bindings_count' => $this->whenHas('credentialed_tenant_bindings_count', fn () => (int) $this->credentialed_tenant_bindings_count),
            'vendor_label_purchase_tenants_count' => $this->whenHas('vendor_label_purchase_tenants_count', fn () => (int) $this->vendor_label_purchase_tenants_count),
            'labels_count' => $this->whenCounted('labels'),
            'rate_quotes_count' => $this->whenCounted('rateQuotes'),
            'active_rate_quotes_count' => $this->whenHas('active_rate_quotes_count', fn () => (int) $this->active_rate_quotes_count),

            'last_label_at' => $this->whenHas('last_label_at', fn () => $this->asDate($this->last_label_at)),
            'last_rate_quote_at' => $this->whenHas('last_rate_quote_at', fn () => $this->asDate($this->last_rate_quote_at)),
            'last_used_at' => $this->whenHas('last_label_at', fn () => $this->lastUsedAt()),

            'shipments_count' => $this->whenHas('shipments_count', fn () => (int) $this->shipments_count),
            'shipment_status_breakdown' => $this->whenHas(
                'shipment_status_breakdown',
                fn () => $this->statusBreakdown(),
            ),

            'webhook_url' => $this->when($this->isDetailPayload(), fn () => $this->webhookUrl()),
            'driver' => $this->when($this->isDetailPayload(), fn () => $this->driverDescriptor()),

            'tenant_bindings' => $this->whenLoaded(
                'tenantBindings',
                fn () => $this->tenantBindings->map(fn (TenantShippingProvider $binding) => [
                    'id' => $binding->id,
                    'tenant_id' => $binding->tenant_id,
                    'tenant' => $binding->relationLoaded('tenant') && $binding->tenant
                        ? [
                            'id' => $binding->tenant->id,
                            'code' => $binding->tenant->code,
                            'name' => $binding->tenant->name,
                        ]
                        : null,
                    'is_active' => (int) $binding->is_active,
                    // Boolean only. The encrypted blob never leaves the server.
                    'has_credentials' => (bool) $binding->has_credentials,
                    'vendor_label_purchase_enabled' => (int) $binding->vendor_label_purchase_enabled,
                    'created_at' => $binding->created_at,
                    'updated_at' => $binding->updated_at,
                ])->values(),
            ),

            'recent_labels' => $this->whenLoaded(
                'labels',
                fn () => $this->labels->map(fn (ShipmentLabel $label) => [
                    'id' => $label->id,
                    'tenant_id' => $label->tenant_id,
                    'tenant_name' => $label->relationLoaded('tenant') && $label->tenant
                        ? $label->tenant->name
                        : null,
                    'shipment_id' => $label->shipment_id,
                    // Readable order reference — present only when the
                    // controller nested-loaded shipment.order.
                    'order_number' => $label->relationLoaded('shipment')
                        && $label->shipment?->relationLoaded('order')
                        ? $label->shipment?->order?->order_number
                        : null,
                    'tracking_number' => $label->tracking_number,
                    'created_at' => $label->created_at,
                ])->values(),
            ),

            'recent_rate_quotes' => $this->whenLoaded(
                'rateQuotes',
                fn () => $this->rateQuotes->map(fn (ProviderRateQuote $quote) => [
                    'id' => $quote->id,
                    'tenant_id' => $quote->tenant_id,
                    'tenant_name' => $quote->relationLoaded('tenant') && $quote->tenant
                        ? $quote->tenant->name
                        : null,
                    'shipment_id' => $quote->shipment_id,
                    'order_number' => $quote->relationLoaded('shipment')
                        && $quote->shipment?->relationLoaded('order')
                        ? $quote->shipment?->order?->order_number
                        : null,
                    // DECIMAL(10,2) stays a string end-to-end — never a float.
                    'amount' => $quote->amount === null ? null : (string) $quote->amount,
                    'currency_code' => $quote->relationLoaded('currency') && $quote->currency
                        ? $quote->currency->code
                        : null,
                    'expires_at' => $quote->expires_at,
                    'is_expired' => (bool) $quote->is_expired,
                    'created_at' => $quote->created_at,
                ])->values(),
            ),
        ];

        return array_filter(
            $payload,
            fn ($value) => ! $value instanceof MissingValue,
        );
    }

    /**
     * Only the detail endpoint eager-loads the activation roster; the list
     * endpoint must keep its 8-key shape.
     */
    protected function isDetailPayload(): bool
    {
        return $this->resource->relationLoaded('tenantBindings');
    }

    /**
     * loadMax aliases are not declared in $casts, so they arrive as raw
     * datetime strings — normalize so JSON carries the same ISO shape as
     * created_at/updated_at.
     */
    protected function asDate(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return $value instanceof Carbon ? $value : Carbon::parse((string) $value);
    }

    /**
     * Most recent activity of any kind — the later of the two loadMax values.
     */
    protected function lastUsedAt(): ?Carbon
    {
        $candidates = array_values(array_filter([
            $this->asDate($this->last_label_at),
            $this->asDate($this->last_rate_quote_at),
        ]));

        if ($candidates === []) {
            return null;
        }

        usort($candidates, fn (Carbon $a, Carbon $b) => $b <=> $a);

        return $candidates[0];
    }

    /**
     * Zero-filled tally keyed by the ShipmentStatus int, returned as an
     * **object** so the client receives `{"1":0,…,"7":0}`.
     *
     * Returning an array here does NOT work, and casting the keys to string
     * does not save it: PHP canonicalizes a numeric string key straight back
     * to an int, so the map stays int-keyed — and
     * `ConditionallyLoadsAttributes::filter()` recurses into every nested
     * array of a resource and runs `array_values()` on any whose keys are all
     * numeric. That silently re-indexed 1..7 to 0..6, turning the map into a
     * positional JSON list and shifting every status by one. An stdClass is
     * skipped by that recursion (`is_array()` is false) and encodes as a JSON
     * object, which is what the contract and the frontend's
     * `Record<string, number>` both expect.
     */
    protected function statusBreakdown(): \stdClass
    {
        $breakdown = [];

        foreach ((array) $this->shipment_status_breakdown as $status => $count) {
            $breakdown[(string) $status] = (int) $count;
        }

        return (object) $breakdown;
    }

    /**
     * The carrier's public ingest endpoint. POST-only and unauthenticated —
     * it is an address, not a secret, and the UI renders it as plain text
     * rather than a link for exactly that reason.
     */
    protected function webhookUrl(): string
    {
        return route('webhooks.shipping-providers.store', ['provider' => $this->code]);
    }

    /**
     * Which container binding this provider's code resolves to.
     * `bound` false means requests fall through to the configured default.
     */
    protected function driverDescriptor(): array
    {
        $binding = "carrier.{$this->code}";

        return [
            'binding' => $binding,
            'bound' => app()->bound($binding),
            'default' => (string) config('shippingprovider.default_driver'),
        ];
    }
}
