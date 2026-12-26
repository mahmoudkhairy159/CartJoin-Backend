<?php

declare(strict_types=1);

namespace Modules\Dashboard\Tests\Feature;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Dashboard\App\Contracts\DashboardServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class DashboardControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_dashboard_surfaces_require_authentication(): void
    {
        $this->getJson('/api/admin/v1/dashboard/widgets/overview')->assertUnauthorized();
        $this->getJson('/api/tenant/v1/dashboard/widgets/overview')->assertUnauthorized();
        $this->getJson('/api/vendor/v1/dashboard/widgets/overview')->assertUnauthorized();
    }

    public function test_authenticated_admin_without_dashboard_permission_is_forbidden(): void
    {
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => [],
        ]);
        $admin = Admin::create([
            'role_id' => $role->id,
            'name' => 'Restricted Admin',
            'email' => 'restricted-dashboard-admin@example.test',
            'password' => 'Secret123!',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->actingAs($admin, 'admin-api')
            ->getJson('/api/admin/v1/dashboard/widgets/overview')
            ->assertForbidden();
    }

    public function test_tenant_dashboard_passes_authenticated_tenant_scope_to_service(): void
    {
        [$tenant, $admin] = $this->tenantAdmin();
        // The service is mocked, so the response echoes this fixture: it has to
        // carry the period the request asks for, or the assertion below is
        // checking the default against itself.
        $payload = $this->payload('overview', '7d');

        $service = Mockery::mock(DashboardServiceInterface::class);
        // Five arguments, not six: the controller leaves `$vendorId` to the
        // interface's default, and Mockery matches on arity as well as values.
        $service->shouldReceive('widget')->once()->with('tenant-api', $admin->id, 'overview', '7d', $tenant->id)->andReturn($payload);
        $this->app->instance(DashboardServiceInterface::class, $service);

        $this->actingAs($admin, 'tenant-api')
            ->getJson('/api/tenant/v1/dashboard/widgets/overview?period=7d')
            ->assertOk()
            ->assertJsonPath('data.key', 'overview')
            ->assertJsonPath('data.period', '7d');
    }

    public function test_vendor_dashboard_requires_an_approved_workspace(): void
    {
        [$tenant, $vendor, $admin] = $this->vendorAdmin();

        $this->actingAs($admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->getJson('/api/vendor/v1/dashboard/widgets/overview')
            ->assertNotFound();

        TenantVendor::create([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'status' => TenantVendorStatus::PENDING->value,
        ]);

        $this->actingAs($admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->getJson('/api/vendor/v1/dashboard/widgets/overview')
            ->assertNotFound();
    }

    public function test_vendor_dashboard_passes_both_vendor_and_tenant_scope_to_service(): void
    {
        [$tenant, $vendor, $admin] = $this->vendorAdmin();
        TenantVendor::create([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);

        $service = Mockery::mock(DashboardServiceInterface::class);
        $service->shouldReceive('widget')->once()->with('vendor-api', $admin->id, 'sales', '30d', $tenant->id, $vendor->id)->andReturn($this->payload('sales', '30d'));
        $this->app->instance(DashboardServiceInterface::class, $service);

        $this->actingAs($admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->getJson('/api/vendor/v1/dashboard/widgets/sales?period=30d')
            ->assertOk()
            ->assertJsonPath('data.key', 'sales');
    }

    public function test_vendor_dashboard_summary_requires_an_approved_workspace(): void
    {
        [$tenant, , $admin] = $this->vendorAdmin();

        $this->actingAs($admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->getJson('/api/vendor/v1/dashboard/summary')
            ->assertNotFound();
    }

    public function test_vendor_dashboard_summary_combines_all_widget_keys_in_one_response(): void
    {
        [$tenant, $vendor, $admin] = $this->vendorAdmin();
        TenantVendor::create([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);

        $service = Mockery::mock(DashboardServiceInterface::class);
        $service->shouldReceive('vendorSummary')
            ->once()
            ->with($admin->id, '7d', $tenant->id, $vendor->id)
            ->andReturn([
                'overview' => $this->payload('overview', '7d'),
                'sales' => $this->payload('sales', '7d'),
                'open_orders' => $this->payload('open_orders', '7d'),
                'low_stock' => $this->payload('low_stock', '7d'),
                'product_review' => $this->payload('product_review', '7d'),
                // Composite keys added 2026-09-21 — the summary must carry
                // them alongside the original five.
                'sales_trend' => $this->payload('sales_trend', '7d'),
                'orders_by_status' => $this->payload('orders_by_status', '7d'),
                'top_products' => $this->payload('top_products', '7d'),
                'recent_orders' => $this->payload('recent_orders', '7d'),
                'low_stock_items' => $this->payload('low_stock_items', '7d'),
            ]);
        $this->app->instance(DashboardServiceInterface::class, $service);

        $this->actingAs($admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->getJson('/api/vendor/v1/dashboard/summary?period=7d')
            ->assertOk()
            ->assertJsonPath('data.overview.key', 'overview')
            ->assertJsonPath('data.sales.key', 'sales')
            ->assertJsonPath('data.open_orders.key', 'open_orders')
            ->assertJsonPath('data.low_stock.key', 'low_stock')
            ->assertJsonPath('data.product_review.key', 'product_review')
            ->assertJsonPath('data.sales_trend.key', 'sales_trend')
            ->assertJsonPath('data.orders_by_status.key', 'orders_by_status')
            ->assertJsonPath('data.top_products.key', 'top_products')
            ->assertJsonPath('data.recent_orders.key', 'recent_orders')
            ->assertJsonPath('data.low_stock_items.key', 'low_stock_items');
    }

    /**
     * Each new composite key is reachable on the existing per-key route under
     * the existing `dashboard.show` permission — no new ACL key.
     */
    #[DataProvider('vendorCompositeKeys')]
    public function test_vendor_composite_widget_keys_are_reachable_on_the_per_key_route(string $key): void
    {
        [$tenant, $vendor, $admin] = $this->vendorAdmin();
        TenantVendor::create([
            'tenant_id' => $tenant->id,
            'vendor_id' => $vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);

        $service = Mockery::mock(DashboardServiceInterface::class);
        $service->shouldReceive('widget')->once()
            ->with('vendor-api', $admin->id, $key, 'today', $tenant->id, $vendor->id)
            ->andReturn($this->payload($key));
        $this->app->instance(DashboardServiceInterface::class, $service);

        $this->actingAs($admin, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $tenant->id)
            ->getJson('/api/vendor/v1/dashboard/widgets/'.$key)
            ->assertOk()
            ->assertJsonPath('data.key', $key);
    }

    /** @return array<string, array{0: string}> */
    public static function vendorCompositeKeys(): array
    {
        return [
            'sales_trend' => ['sales_trend'],
            'orders_by_status' => ['orders_by_status'],
            'top_products' => ['top_products'],
            'recent_orders' => ['recent_orders'],
            'low_stock_items' => ['low_stock_items'],
        ];
    }

    public function test_invalid_period_returns_project_validation_envelope(): void
    {
        [$tenant, $admin] = $this->tenantAdmin();

        $this->actingAs($admin, 'tenant-api')
            ->getJson('/api/tenant/v1/dashboard/widgets/overview?period=year')
            ->assertUnprocessable()
            ->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors(['period']);
    }

    public function test_unknown_widget_returns_not_found(): void
    {
        $admin = $this->platformAdmin();
        $service = Mockery::mock(DashboardServiceInterface::class);
        $service->shouldReceive('widget')->once()->andThrow((new ModelNotFoundException)->setModel('DashboardWidget'));
        $this->app->instance(DashboardServiceInterface::class, $service);

        $this->actingAs($admin, 'admin-api')
            ->getJson('/api/admin/v1/dashboard/widgets/unknown')
            ->assertNotFound();
    }

    private function platformAdmin(): Admin
    {
        $role = Role::create(['permission_type' => Role::PERMISSION_TYPE_ALL]);

        return Admin::create(['role_id' => $role->id, 'name' => 'Dashboard Admin', 'email' => 'dashboard-admin@example.test', 'password' => 'Secret123!', 'is_active' => 1, 'blocked' => 0]);
    }

    private function tenantAdmin(): array
    {
        $tenant = Tenant::create(['code' => 'DASH-TENANT', 'email' => 'dashboard-tenant@example.test', 'phone' => '+201000000991', 'is_active' => 1]);
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_ALL]);
        // `username` and `phone` are both NOT NULL on `tenant_admins`; without
        // them both tenant cases in this file died in setup rather than testing
        // anything.
        $admin = TenantAdmin::create(['tenant_id' => $tenant->id, 'role_id' => $role->id, 'username' => 'dashboard-tenant-admin', 'phone' => '+201000000994', 'name' => 'Dashboard Tenant Admin', 'email' => 'dashboard-tenant-admin@example.test', 'password' => 'Secret123!', 'is_active' => 1, 'blocked' => 0]);

        return [$tenant, $admin];
    }

    private function vendorAdmin(): array
    {
        $tenant = Tenant::create(['code' => 'DASH-VENDOR', 'email' => 'dashboard-vendor-tenant@example.test', 'phone' => '+201000000992', 'is_active' => 1]);
        $vendor = Vendor::create(['slug' => 'dashboard-vendor', 'email' => 'dashboard-vendor@example.test', 'phone' => '+201000000993', 'is_active' => 1]);
        $role = VendorRole::create(['vendor_id' => $vendor->id, 'permission_type' => VendorRole::PERMISSION_TYPE_ALL]);
        $admin = VendorAdmin::create(['vendor_id' => $vendor->id, 'role_id' => $role->id, 'name' => 'Dashboard Vendor Admin', 'email' => 'dashboard-vendor-admin@example.test', 'password' => 'Secret123!', 'is_active' => 1, 'blocked' => 0]);

        return [$tenant, $vendor, $admin];
    }

    private function payload(string $key, string $period = 'today'): array
    {
        return ['key' => $key, 'period' => $period, 'available' => true, 'data' => [], 'generated_at' => now()->toIso8601String(), 'cache_ttl_seconds' => 300];
    }
}
