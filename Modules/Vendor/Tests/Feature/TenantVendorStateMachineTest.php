<?php

declare(strict_types=1);

namespace Modules\Vendor\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Settings\App\Contracts\PlatformSettingServiceInterface;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-030-007 / US4 — feature-test coverage for the `TenantVendor` status
 * state machine, the platform's marketplace-approval lifecycle.
 *
 * Pins the documented legal edges:
 *   pending   → approved
 *   pending   → rejected
 *   approved  → suspended
 *   suspended → approved
 *   suspended → pending
 * and one illegal edge (approved → pending) that must return 422. Drives these
 * through the admin API so the controller→service→enum mapping is exercised
 * end-to-end. The state machine itself is **unchanged** by this audit — these
 * tests guard it against silent regression.
 *
 * Verified passing via `php artisan test Modules/Vendor`.
 */
class TenantVendorStateMachineTest extends TestCase
{
    use RefreshDatabase;

    private Admin $superAdmin;

    private Tenant $tenant;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->superAdmin = $this->superAdmin();

        $this->tenant = Tenant::create([
            'code' => 'SM_TENANT',
            'email' => 'sm@example.test',
            'phone' => '+1000000500',
            'is_active' => 1,
        ]);

        $this->vendor = Vendor::create([
            'slug' => 'sm-vendor',
            'email' => 'sm-vendor@example.test',
            'phone' => '+1000000501',
            'is_active' => 1,
        ]);
        $this->provisionOwner($this->vendor);
    }

    private function association(TenantVendorStatus $status): TenantVendor
    {
        return TenantVendor::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $this->vendor->id,
            'status' => $status->value,
        ]);
    }

    private function postTransition(int $id, string $action)
    {
        return $this->actingAs($this->superAdmin, 'admin-api')
            ->postJson("/api/admin/v1/tenant-vendors/{$id}/{$action}");
    }

    // ------------------------------------------------------------------
    // Legal edges
    // ------------------------------------------------------------------

    public function test_pending_can_transition_to_approved(): void
    {
        $association = $this->association(TenantVendorStatus::PENDING);

        $this->postTransition($association->id, 'approve')->assertOk();

        $this->assertSame(
            TenantVendorStatus::APPROVED->value,
            (int) $association->fresh()->status->value
        );
    }

    public function test_only_approved_links_use_vendor_capacity(): void
    {
        app(PlatformSettingServiceInterface::class)->update(['max_vendors_per_tenant' => 1]);
        $approved = $this->association(TenantVendorStatus::APPROVED);
        $otherVendor = Vendor::factory()->create();
        $this->provisionOwner($otherVendor);
        $pending = TenantVendor::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $otherVendor->id,
            'status' => TenantVendorStatus::PENDING,
        ]);

        $this->postTransition($pending->id, 'approve')->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('statusCode', 422)
            ->assertJsonPath('errors.code', 'platform_capacity_exceeded')
            ->assertJsonStructure(['errors' => ['status']]);
        $this->assertSame(TenantVendorStatus::PENDING, $pending->fresh()->status);

        $this->postTransition($approved->id, 'suspend')->assertOk();
        $this->postTransition($pending->id, 'approve')->assertOk();
    }

    public function test_pending_can_transition_to_rejected(): void
    {
        $association = $this->association(TenantVendorStatus::PENDING);

        $this->postTransition($association->id, 'reject')->assertOk();

        $this->assertSame(
            TenantVendorStatus::REJECTED->value,
            (int) $association->fresh()->status->value
        );
    }

    public function test_missing_association_returns_a_localized_404_for_commission_and_transition(): void
    {
        $this->actingAs($this->superAdmin, 'admin-api')->withHeader('Accept-Language', 'ar');

        foreach (['commission' => ['commission_percentage' => '5.00'], 'approve' => []] as $action => $payload) {
            $this->postJson('/api/admin/v1/tenant-vendors/99999/'.$action, $payload)
                ->assertNotFound()
                ->assertJsonPath('success', false)
                ->assertJsonPath('statusCode', 404)
                ->assertJsonPath('message', __('vendor::app.admin.tenant_vendors.not-found', [], 'ar'))
                ->assertJsonMissingPath('errors');
        }
    }

    public function test_vendor_without_a_usable_owner_stays_pending(): void
    {
        $vendor = Vendor::factory()->create();
        $association = TenantVendor::create([
            'tenant_id' => $this->tenant->id,
            'vendor_id' => $vendor->id,
            'status' => TenantVendorStatus::PENDING,
        ]);

        $this->postTransition($association->id, 'approve')->assertUnprocessable();

        self::assertSame(TenantVendorStatus::PENDING, $association->fresh()->status);
    }

    public function test_approved_can_transition_to_suspended(): void
    {
        $association = $this->association(TenantVendorStatus::APPROVED);

        $this->postTransition($association->id, 'suspend')->assertOk();

        $this->assertSame(
            TenantVendorStatus::SUSPENDED->value,
            (int) $association->fresh()->status->value
        );
    }

    public function test_suspended_can_transition_to_approved(): void
    {
        $association = $this->association(TenantVendorStatus::SUSPENDED);

        $this->postTransition($association->id, 'approve')->assertOk();

        $this->assertSame(
            TenantVendorStatus::APPROVED->value,
            (int) $association->fresh()->status->value
        );
    }

    public function test_suspended_can_transition_to_pending(): void
    {
        $association = $this->association(TenantVendorStatus::SUSPENDED);

        $this->postTransition($association->id, 'pending')->assertOk();

        $this->assertSame(
            TenantVendorStatus::PENDING->value,
            (int) $association->fresh()->status->value
        );
    }

    // ------------------------------------------------------------------
    // Illegal edge
    // ------------------------------------------------------------------

    public function test_approved_cannot_transition_to_pending_and_returns_422(): void
    {
        $association = $this->association(TenantVendorStatus::APPROVED);

        $response = $this->postTransition($association->id, 'pending');

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('statusCode', 422);

        // Status is unchanged after a rejected transition.
        $this->assertSame(
            TenantVendorStatus::APPROVED->value,
            (int) $association->fresh()->status->value
        );
    }

    // ------------------------------------------------------------------
    // Helper
    // ------------------------------------------------------------------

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

    private function provisionOwner(Vendor $vendor): void
    {
        $role = VendorRole::create(['vendor_id' => $vendor->id, 'permission_type' => VendorRole::PERMISSION_TYPE_ALL]);
        VendorAdmin::factory()->create(['vendor_id' => $vendor->id, 'role_id' => $role->id, 'is_owner' => 1, 'is_active' => 1, 'blocked' => 0]);
    }
}
