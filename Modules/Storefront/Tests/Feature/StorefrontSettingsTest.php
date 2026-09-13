<?php

declare(strict_types=1);

namespace Modules\Storefront\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Storefront\App\Contracts\StorefrontSettingsServiceInterface;
use Modules\Storefront\App\Models\StorefrontSettings;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * REQ-073-001 — StorefrontSettings service: one row per tenant, safely
 * upserted and updated. REQ-073-002 — home_config persists the tenant layout.
 *
 * Tests the service directly; the HTTP surface is exercised in TenantLeakTest
 * (Phase 7) once routes/controllers exist.
 */
class StorefrontSettingsTest extends TestCase
{
    use RefreshDatabase;

    private StorefrontSettingsServiceInterface $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(StorefrontSettingsServiceInterface::class);
    }

    public function test_get_upserts_a_default_row_per_tenant(): void
    {
        $tenant = $this->createTenant('SEED_A');

        $settings = $this->service->get($tenant->id);

        $this->assertInstanceOf(StorefrontSettings::class, $settings);
        $this->assertSame($tenant->id, $settings->tenant_id);
        $this->assertDatabaseHas('storefront_settings', ['tenant_id' => $tenant->id]);
    }

    public function test_get_is_idempotent_one_row_per_tenant(): void
    {
        $tenant = $this->createTenant('SEED_B');

        $this->service->get($tenant->id);
        $this->service->get($tenant->id);
        $this->service->get($tenant->id);

        $this->assertSame(
            1,
            StorefrontSettings::where('tenant_id', $tenant->id)->count(),
            'Each tenant must have exactly one settings row.',
        );
    }

    public function test_update_persists_fields_including_home_config(): void
    {
        $tenant = $this->createTenant('SEED_C');

        $this->service->update([
            'maintenance_mode' => true,
            'maintenance_message' => 'Back soon!',
            'announcement_bar_enabled' => true,
            'announcement_bar_text' => 'Sale!',
            'home_config' => [
                'sections' => [
                    ['type' => 'banner_placement', 'placement' => 'homepage_hero'],
                    ['type' => 'featured_category', 'category_id' => 12, 'limit' => 8],
                ],
            ],
        ], $tenant->id);

        $settings = $this->service->get($tenant->id);

        $this->assertSame(1, (int) $settings->maintenance_mode);
        $this->assertSame('Back soon!', $settings->maintenance_message);
        $this->assertSame('Sale!', $settings->announcement_bar_text);
        $this->assertIsArray($settings->home_config);
        $this->assertSame('banner_placement', $settings->home_config['sections'][0]['type']);
        $this->assertSame(12, $settings->home_config['sections'][1]['category_id']);
    }

    public function test_update_never_affects_another_tenant(): void
    {
        $tenantA = $this->createTenant('SEED_D');
        $tenantB = $this->createTenant('SEED_E');

        $this->service->update(['maintenance_message' => 'A maintenance'], $tenantA->id);
        $this->service->update(['maintenance_message' => 'B maintenance'], $tenantB->id);

        $this->assertSame('A maintenance', $this->service->get($tenantA->id)->maintenance_message);
        $this->assertSame('B maintenance', $this->service->get($tenantB->id)->maintenance_message);
    }

    public function test_update_strips_body_supplied_tenant_id(): void
    {
        $tenant = $this->createTenant('SEED_F');
        $other = $this->createTenant('SEED_G');

        // A malicious payload tries to retarget the write at $other.
        $this->service->update([
            'tenant_id' => $other->id,
            'maintenance_message' => 'hijack attempt',
        ], $tenant->id);

        $this->assertSame('hijack attempt', $this->service->get($tenant->id)->maintenance_message);
        $this->assertNull($this->service->get($other->id)->maintenance_message);
        $this->assertSame(1, StorefrontSettings::where('tenant_id', $other->id)->count());
    }

    public function test_update_works_when_no_row_exists_yet(): void
    {
        $tenant = $this->createTenant('SEED_H');

        $settings = $this->service->update(['maintenance_mode' => true], $tenant->id);

        $this->assertSame(1, (int) $settings->maintenance_mode);
        $this->assertDatabaseHas('storefront_settings', [
            'tenant_id' => $tenant->id,
            'maintenance_mode' => 1,
        ]);
    }

    private function createTenant(string $code): Tenant
    {
        return Tenant::create([
            'code' => $code,
            'email' => strtolower($code).'@example.test',
            // `tenants.phone` is unique — a fixed number collides the moment
            // a case creates a second tenant.
            'phone' => '+9665'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT),
            'is_active' => 1,
        ]);
    }
}
