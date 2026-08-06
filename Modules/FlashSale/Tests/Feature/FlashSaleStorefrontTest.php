<?php

declare(strict_types=1);

namespace Modules\FlashSale\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\FlashSale\App\Enums\FlashSaleStatus;
use Modules\FlashSale\App\Models\FlashSale;
use Modules\FlashSale\App\Models\FlashSaleTranslation;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * §5.1 — Storefront tenant scoping (Principle I fix).
 *
 * GET /api/user/v1/flash-sales/active must:
 * - Return 404 when no tenant resolves (no header, no auth)
 * - Return only that tenant's active sales with valid X-Tenant-ID
 * - Return 404 with non-existent/non-numeric header
 * - Ignore tenant_id query parameter as a tenant source
 */
class FlashSaleStorefrontTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenantA;

    private Tenant $tenantB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenantA = Tenant::create([
            'code' => 'FSTORE_A',
            'email' => 'fstore-a@example.test',
            'phone' => '+8000000401',
            'is_active' => 1,
        ]);

        $this->tenantB = Tenant::create([
            'code' => 'FSTORE_B',
            'email' => 'fstore-b@example.test',
            'phone' => '+8000000402',
            'is_active' => 1,
        ]);
    }

    private function createActiveFlashSale(int $tenantId): FlashSale
    {
        $sale = FlashSale::create([
            'tenant_id' => $tenantId,
            'status' => FlashSaleStatus::ACTIVE->value,
            'starts_at' => now()->subHour()->toDateTimeString(),
            'ends_at' => now()->addHour()->toDateTimeString(),
        ]);

        FlashSaleTranslation::create([
            'flash_sale_id' => $sale->id,
            'locale' => 'en',
            'name' => 'Active Sale '.$sale->id,
            'slug' => 'active-sale-'.$sale->id,
            'description' => 'Active',
        ]);

        return $sale;
    }

    // ─── No tenant source → 404 ────────────────────────────────────────

    public function test_no_header_no_auth_returns_404(): void
    {
        $this->createActiveFlashSale($this->tenantA->id);

        $this->getJson('/api/user/v1/flash-sales/active')
            ->assertStatus(404);
    }

    public function test_tenant_id_query_param_is_ignored(): void
    {
        $this->createActiveFlashSale($this->tenantA->id);

        // tenant_id as query param is NOT a valid tenant source.
        $this->getJson('/api/user/v1/flash-sales/active?tenant_id='.$this->tenantA->id)
            ->assertStatus(404);
    }

    // ─── Valid X-Tenant-ID → scoped results ────────────────────────────

    public function test_valid_header_returns_own_tenant_sales(): void
    {
        $saleA = $this->createActiveFlashSale($this->tenantA->id);
        $this->createActiveFlashSale($this->tenantB->id);

        $response = $this->getJson(
            '/api/user/v1/flash-sales/active',
            ['X-Tenant-ID' => (string) $this->tenantA->id]
        );

        $response->assertOk();

        $ids = collect($response->json('data.data'))->pluck('id');
        $this->assertTrue($ids->contains($saleA->id));
        $this->assertFalse($ids->contains(
            FlashSale::where('tenant_id', $this->tenantB->id)->first()->id
        ));
    }

    // ─── Invalid X-Tenant-ID → 404 ─────────────────────────────────────

    public function test_non_numeric_header_returns_404(): void
    {
        $this->getJson(
            '/api/user/v1/flash-sales/active',
            ['X-Tenant-ID' => 'abc']
        )->assertStatus(404);
    }

    public function test_nonexistent_header_returns_404(): void
    {
        $this->getJson(
            '/api/user/v1/flash-sales/active',
            ['X-Tenant-ID' => '999999']
        )->assertStatus(404);
    }

    public function test_zero_header_returns_404(): void
    {
        $this->getJson(
            '/api/user/v1/flash-sales/active',
            ['X-Tenant-ID' => '0']
        )->assertStatus(404);
    }
}
