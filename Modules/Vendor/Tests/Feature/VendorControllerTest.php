<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Tests\TestCase;

/**
 * REQ-030-007 / US4 — baseline feature-test coverage for the Vendor module's
 * admin surface (Platform Admin CRUD of the global `Vendor` organization).
 *
 * Constitution Principle VII (Observability and Testability): the module had
 * zero test coverage before this audit. Pins the canonical auth/permission/
 * validation/CRUD envelopes for `admin-api.vendors.*` so a future refactor
 * cannot silently regress them. The vendor-portal dual-scoping contract is
 * covered separately in `VendorPortalDualScopingTest`.
 *
 * Verified passing via `php artisan test Modules/Vendor`.
 */
class VendorControllerTest extends TestCase
{
    use RefreshDatabase;

    private Admin $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = $this->superAdmin();
    }

    // ------------------------------------------------------------------
    // Auth / permission gates
    // ------------------------------------------------------------------

    public function test_admin_index_unauthenticated_is_rejected(): void
    {
        $this->getJson('/api/admin/v1/vendors')->assertUnauthorized();
    }

    public function test_admin_without_permission_is_forbidden(): void
    {
        $denied = $this->deniedAdmin();

        $response = $this->actingAs($denied, 'admin-api')->getJson('/api/admin/v1/vendors');

        $response->assertForbidden();
        $response->assertJsonPath('statusCode', 403);
    }

    // ------------------------------------------------------------------
    // Validation
    // ------------------------------------------------------------------

    public function test_admin_store_validation_failure_returns_422(): void
    {
        // Missing the required unique `email` (and locale name payload).
        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson('/api/admin/v1/vendors', [
                'slug' => 'will-be-rejected',
            ]);

        // FormRequest::failedValidation() returns {errors, message,
        // statusCode} — no `success` key (project convention).
        $response->assertStatus(422);
        $response->assertJsonStructure(['errors', 'message', 'statusCode']);
        $response->assertJsonPath('statusCode', 422);
    }

    // ------------------------------------------------------------------
    // CRUD matrix — show / not-found
    // ------------------------------------------------------------------

    public function test_admin_show_existing_vendor_returns_200(): void
    {
        $vendor = $this->createVendor();

        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->getJson('/api/admin/v1/vendors/'.$vendor->id);

        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    public function test_hard_delete_refuses_to_remove_a_vendor_with_retainable_link_history(): void
    {
        $vendor = Vendor::factory()->create();
        $tenant = Tenant::factory()->create();
        $link = TenantVendor::create(['tenant_id' => $tenant->id, 'vendor_id' => $vendor->id, 'status' => TenantVendorStatus::SUSPENDED]);

        $this->actingAs($this->superAdmin, 'admin-api')->deleteJson('/api/admin/v1/vendors/'.$vendor->id)->assertConflict();

        $this->assertDatabaseHas('vendors', ['id' => $vendor->id]);
        $this->assertDatabaseHas('tenant_vendors', ['id' => $link->id]);
    }

    public function test_admin_show_missing_vendor_returns_404(): void
    {
        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->getJson('/api/admin/v1/vendors/999999');

        $response->assertNotFound();
    }

    public function test_admin_index_succeeds_for_authorized_admin(): void
    {
        $this->createVendor();

        $response = $this->actingAs($this->superAdmin, 'admin-api')
            ->getJson('/api/admin/v1/vendors');

        $response->assertOk();
        $response->assertJsonPath('success', true);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    private function createVendor(): Vendor
    {
        return Vendor::create([
            'slug' => 'test-vendor',
            'email' => 'test-vendor@example.test',
            'phone' => '+1000000400',
            'is_active' => 1,
        ]);
    }

    private function superAdmin(): Admin
    {
        $role = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_ALL,
            'permissions' => null,
        ]);

        return Admin::create([
            'name' => 'Platform Super Admin',
            'username' => 'platform_super_admin',
            'email' => 'super@example.test',
            'phone' => '+2000000000',
            'password' => 'Secret-1!',
            'role_id' => $role->id,
            'is_active' => 1,
        ]);
    }

    private function deniedAdmin(): Admin
    {
        $restricted = Role::create([
            'permission_type' => Role::PERMISSION_TYPE_CUSTOM,
            'permissions' => [],
        ]);

        return Admin::create([
            'name' => 'No Permission Admin',
            'username' => 'no_perm_admin',
            'email' => 'noperm@example.test',
            'phone' => '+2020000000',
            'password' => 'Sup3rSecret!3',
            'role_id' => $restricted->id,
            'is_active' => 1,
        ]);
    }
}
