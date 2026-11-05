<?php

declare(strict_types=1);

namespace Modules\ShippingProvider\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Currency\App\Models\Currency;
use Modules\Shipping\App\Enums\ShipmentStatus;
use Modules\Shipping\App\Models\Shipment;
use Modules\ShippingProvider\App\Models\ProviderRateQuote;
use Modules\ShippingProvider\App\Models\ShipmentLabel;
use Modules\ShippingProvider\App\Models\ShippingProvider;
use Modules\ShippingProvider\App\Models\TenantShippingProvider;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * Platform-admin shipping-provider DETAIL payload.
 *
 * `shipping_providers` is a global registry of 8 columns, so the detail
 * screen is entirely aggregates over tenant_shipping_providers,
 * shipment_labels and provider_rate_quotes. These tests pin:
 *
 *   1. The list endpoint keeps its original 8-key shape (no aggregate leak).
 *   2. The detail endpoint carries every adoption/usage count, with
 *      `active_tenant_bindings_count` respecting is_active — TenantShipping-
 *      Provider's ActiveScope no-ops on the admin-api guard, so the count
 *      closure states the predicate itself.
 *   3. `shipment_status_breakdown` is zero-filled across ShipmentStatus and
 *      counts only shipments reached through shipment_labels (the sole
 *      provider→shipment path: `shipments` has no provider_id).
 *   4. SECURITY: `credentials` never appears anywhere in the payload — only
 *      the derived `has_credentials` boolean and an aggregate count.
 *      `label_path` / `label_url` and rate-quote `metadata` are likewise
 *      absent.
 */
class AdminShippingProviderDetailTest extends TestCase
{
    use RefreshDatabase;

    private Admin $admin;

    private ShippingProvider $provider;

    private Tenant $tenantA;

    private Tenant $tenantB;

    private Currency $currency;

    protected function setUp(): void
    {
        parent::setUp();

        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_ALL,
            'permissions' => null,
        ]);

        $this->admin = Admin::create([
            'name' => 'Registry Admin',
            'username' => 'registry_admin',
            'email' => 'registry-admin@example.test',
            'phone' => '3100000001',
            'password' => 'secret',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);

        $this->provider = ShippingProvider::create([
            'code' => 'acme-express',
            'name' => 'Acme Express',
            'status' => 1,
            'supports_labels' => 1,
            'supports_tracking' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'SPDA',
            'email' => 'spda@example.test',
            'phone' => '+6200000001',
            'is_active' => 1,
            'en' => ['name' => 'Tenant A', 'slug' => 'tenant-a'],
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'SPDB',
            'email' => 'spdb@example.test',
            'phone' => '+6200000002',
            'is_active' => 1,
            'en' => ['name' => 'Tenant B', 'slug' => 'tenant-b'],
        ]);

        $this->currency = Currency::create([
            'code' => 'USD',
            'symbol' => '$',
            'exchange_rate' => 1,
            'is_active' => 1,
            'en' => ['name' => 'US Dollar'],
        ]);
    }

    private function seedActivity(): void
    {
        // Two bindings: one active + credentialed + vendor purchase on,
        // one inactive with no credentials.
        TenantShippingProvider::create([
            'tenant_id' => $this->tenantA->id,
            'provider_id' => $this->provider->id,
            'credentials' => ['api_key' => 'super-secret-token'],
            'is_active' => 1,
            'vendor_label_purchase_enabled' => 1,
        ]);

        TenantShippingProvider::create([
            'tenant_id' => $this->tenantB->id,
            'provider_id' => $this->provider->id,
            'is_active' => 0,
            'vendor_label_purchase_enabled' => 0,
        ]);

        $delivered = Shipment::create([
            'tenant_id' => $this->tenantA->id,
            'order_id' => 1,
            'status' => ShipmentStatus::DELIVERED,
            'carrier' => 'Acme Express',
        ]);

        $inTransit = Shipment::create([
            'tenant_id' => $this->tenantA->id,
            'order_id' => 2,
            'status' => ShipmentStatus::IN_TRANSIT,
            'carrier' => 'Acme Express',
        ]);

        // Not labelled through this provider — must NOT be counted.
        Shipment::create([
            'tenant_id' => $this->tenantA->id,
            'order_id' => 3,
            'status' => ShipmentStatus::PENDING,
            'carrier' => 'Someone Else',
        ]);

        foreach ([$delivered, $inTransit] as $shipment) {
            ShipmentLabel::create([
                'tenant_id' => $shipment->tenant_id,
                'shipment_id' => $shipment->id,
                'provider_id' => $this->provider->id,
                'label_path' => 'shipment-labels/secret-label.pdf',
                'tracking_number' => 'TRK-'.$shipment->id,
            ]);
        }

        ProviderRateQuote::create([
            'tenant_id' => $this->tenantA->id,
            'provider_id' => $this->provider->id,
            'shipment_id' => $delivered->id,
            'amount' => '12.50',
            'currency_id' => $this->currency->id,
            'expires_at' => now()->addDay(),
            'metadata' => ['carrier_account' => 'ACCT-9931'],
        ]);

        ProviderRateQuote::create([
            'tenant_id' => $this->tenantB->id,
            'provider_id' => $this->provider->id,
            'shipment_id' => null,
            'amount' => '7.00',
            'currency_id' => $this->currency->id,
            'expires_at' => now()->subDay(),
        ]);
    }

    /**
     * Create a label at an explicit `created_at`.
     *
     * `created_at`/`updated_at` are NOT in ShipmentLabel::$fillable, so
     * passing them to `create()` silently drops them and Eloquent stamps
     * `now()` on every row — which is how the ordering assertion below first
     * failed against rows that all shared one timestamp. Setting the
     * attribute before `save()` marks it dirty, and `updateTimestamps()`
     * leaves a dirty timestamp alone.
     */
    private function labelCreatedAt(string $tracking, int $shipmentId, \Illuminate\Support\Carbon $at): ShipmentLabel
    {
        $label = new ShipmentLabel([
            'tenant_id' => $this->tenantA->id,
            'shipment_id' => $shipmentId,
            'provider_id' => $this->provider->id,
            'tracking_number' => $tracking,
        ]);

        $label->created_at = $at;
        $label->updated_at = $at;
        $label->save();

        return $label;
    }

    public function test_list_payload_keeps_the_eight_key_registry_shape(): void
    {
        $this->seedActivity();

        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/shipping-providers');

        $response->assertOk();

        $row = $response->json('data.data.0');

        $this->assertSame([
            'id', 'code', 'name', 'status', 'supports_labels',
            'supports_tracking', 'created_at', 'updated_at',
        ], array_keys($row));
    }

    public function test_detail_payload_carries_adoption_and_usage_aggregates(): void
    {
        $this->seedActivity();

        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson("/api/admin/v1/shipping-providers/{$this->provider->id}");

        $response->assertOk();

        $response->assertJsonPath('data.tenant_bindings_count', 2);
        // Explicit is_active predicate — the ActiveScope does not apply here.
        $response->assertJsonPath('data.active_tenant_bindings_count', 1);
        $response->assertJsonPath('data.credentialed_tenant_bindings_count', 1);
        $response->assertJsonPath('data.vendor_label_purchase_tenants_count', 1);
        $response->assertJsonPath('data.labels_count', 2);
        $response->assertJsonPath('data.rate_quotes_count', 2);
        $response->assertJsonPath('data.active_rate_quotes_count', 1);

        $this->assertNotNull($response->json('data.last_label_at'));
        $this->assertNotNull($response->json('data.last_rate_quote_at'));
        $this->assertNotNull($response->json('data.last_used_at'));

        $response->assertJsonPath('data.driver.binding', 'carrier.acme-express');
        $response->assertJsonPath('data.driver.default', config('shippingprovider.default_driver'));
        $this->assertIsBool($response->json('data.driver.bound'));

        $this->assertStringContainsString(
            'webhooks/shipping-providers/acme-express',
            (string) $response->json('data.webhook_url'),
        );
    }

    public function test_shipment_status_breakdown_is_zero_filled_and_label_scoped(): void
    {
        $this->seedActivity();

        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson("/api/admin/v1/shipping-providers/{$this->provider->id}");

        $response->assertOk();

        $breakdown = $response->json('data.shipment_status_breakdown');

        foreach (ShipmentStatus::values() as $value) {
            $this->assertArrayHasKey((string) $value, $breakdown);
        }

        $this->assertSame(1, $breakdown[(string) ShipmentStatus::DELIVERED->value]);
        $this->assertSame(1, $breakdown[(string) ShipmentStatus::IN_TRANSIT->value]);
        // The unlabelled shipment is invisible to this provider.
        $this->assertSame(0, $breakdown[(string) ShipmentStatus::PENDING->value]);
        $response->assertJsonPath('data.shipments_count', 2);
    }

    public function test_embedded_collections_are_capped_at_ten_newest_first(): void
    {
        $this->seedActivity();

        for ($i = 0; $i < 14; $i++) {
            $this->labelCreatedAt('BULK-'.$i, 900 + $i, now()->addMinutes($i + 1));
        }

        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson("/api/admin/v1/shipping-providers/{$this->provider->id}");

        $response->assertOk();

        $labels = $response->json('data.recent_labels');
        $this->assertCount(10, $labels);
        $this->assertSame('BULK-13', $labels[0]['tracking_number']);
        // The count reflects the true total, not the capped preview.
        $response->assertJsonPath('data.labels_count', 16);
    }

    public function test_rate_quote_amount_is_a_string_and_currency_code_resolves(): void
    {
        $this->seedActivity();

        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson("/api/admin/v1/shipping-providers/{$this->provider->id}");

        $response->assertOk();

        $quotes = $response->json('data.recent_rate_quotes');
        $this->assertCount(2, $quotes);

        foreach ($quotes as $quote) {
            $this->assertIsString($quote['amount']);
            $this->assertSame('USD', $quote['currency_code']);
            $this->assertArrayHasKey('is_expired', $quote);
        }
    }

    public function test_tenant_bindings_expose_only_a_has_credentials_boolean(): void
    {
        $this->seedActivity();

        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson("/api/admin/v1/shipping-providers/{$this->provider->id}");

        $response->assertOk();

        $bindings = collect($response->json('data.tenant_bindings'))->keyBy('tenant_id');

        $this->assertTrue($bindings[$this->tenantA->id]['has_credentials']);
        $this->assertFalse($bindings[$this->tenantB->id]['has_credentials']);
        $this->assertSame('Tenant A', $bindings[$this->tenantA->id]['tenant']['name']);
        $this->assertSame('SPDA', $bindings[$this->tenantA->id]['tenant']['code']);
    }

    /**
     * The security assertion this whole surface hangs on.
     */
    public function test_credentials_and_other_secrets_never_appear_in_the_payload(): void
    {
        $this->seedActivity();

        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson("/api/admin/v1/shipping-providers/{$this->provider->id}");

        $response->assertOk();

        $raw = $response->getContent();

        $this->assertStringNotContainsString('credentials"', str_replace('has_credentials"', '', $raw));
        $this->assertStringNotContainsString('super-secret-token', $raw);
        $this->assertStringNotContainsString('label_path', $raw);
        $this->assertStringNotContainsString('label_url', $raw);
        $this->assertStringNotContainsString('metadata', $raw);
        $this->assertStringNotContainsString('ACCT-9931', $raw);
    }

    public function test_unknown_provider_is_a_404(): void
    {
        $response = $this->actingAs($this->admin, 'admin-api')
            ->getJson('/api/admin/v1/shipping-providers/999999');

        $response->assertNotFound();
    }
}
