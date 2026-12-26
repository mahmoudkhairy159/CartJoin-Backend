<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Modules\Admin\App\Models\Admin;
use Modules\Admin\App\Models\Role;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Contracts\VendorAdminInviteServiceInterface;
use Modules\VendorAdmin\App\Contracts\VendorAdminServiceInterface;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorAdminInvite;
use Modules\VendorAdmin\App\Models\VendorRole;
use Tests\TestCase;

/**
 * REQ-031-005 (MEDIUM) / REQ-031-006 (MEDIUM) / US3 — delete/restore consistency.
 *
 * Before this audit, admin/vendor-portal `destroy` hard-deleted `vendor_admins`
 * while the self-service Auth-module path soft-removed via `deleted_by_user_at`
 * — two inconsistent delete paths. `restoreVendorAdminAccount` only set
 * `is_active = 1` and never cleared `deleted_by_user_at`, so a restored account
 * was never genuinely restored. This file pins the closed consistency:
 *   - destroy sets `deleted_by_user_at` (row preserved, NOT hard-deleted);
 *   - restore clears `deleted_by_user_at` and reactivates `is_active`.
 *
 * NOTE: per the human override in `prompt.md`, this test file is **written but
 * not executed** — it exists for a later human run.
 */
class VendorAdminDeleteRestoreTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendor;

    private VendorRole $role;

    private VendorAdmin $staff;

    private Tenant $tenantA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Vendor::create([
            'slug' => 'del-vendor',
            'email' => 'del-vendor@example.test',
            'phone' => '+1000000501',
            'is_active' => 1,
        ]);

        $this->role = VendorRole::create([
            'vendor_id' => $this->vendor->id,
            'permission_type' => 'all',
        ]);

        $this->staff = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $this->role->id,
            'name' => 'Staff To Delete',
            'email' => 'del-staff@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $this->tenantA = Tenant::create([
            'code' => 'DEL_TENANT_A',
            'email' => 'del-a@example.test',
            'phone' => '+1000000502',
            'is_active' => 1,
        ]);
        TenantVendor::create([
            'tenant_id' => $this->tenantA->id,
            'vendor_id' => $this->vendor->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);
    }

    /**
     * REQ-031-005 — admin-surface destroy soft-removes (sets
     * deleted_by_user_at, preserves the row).
     */
    public function test_admin_destroy_soft_removes_vendor_admin(): void
    {
        $admin = $this->actingAsAdminOwner();

        $response = $admin->deleteJson('/api/admin/v1/vendor-admins/'.$this->staff->id);

        $response->assertOk();
        $response->assertJsonPath('success', true);

        // Row preserved, marker set (not hard-deleted).
        $this->assertDatabaseHas('vendor_admins', ['id' => $this->staff->id]);
        $this->assertNotNull(
            VendorAdmin::withRemoved()->findOrFail($this->staff->id)->deleted_by_user_at,
            'destroy must set deleted_by_user_at'
        );
    }

    /**
     * REQ-031-005 — vendor-portal destroy soft-removes too (same service path).
     */
    public function test_vendor_portal_destroy_soft_removes_vendor_admin(): void
    {
        // The vendor owner deletes their own staff (same vendor scope).
        $owner = VendorAdmin::create([
            'vendor_id' => $this->vendor->id,
            'role_id' => $this->role->id,
            'name' => 'Portal Owner',
            'email' => 'portal-owner@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        $response = $this->actingAs($owner, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->deleteJson('/api/vendor/v1/vendor-staff/'.$this->staff->id);

        $response->assertOk();
        $response->assertJsonPath('success', true);

        $this->assertDatabaseHas('vendor_admins', ['id' => $this->staff->id]);
        $this->assertNotNull(
            VendorAdmin::withRemoved()->findOrFail($this->staff->id)->deleted_by_user_at,
            'portal destroy must set deleted_by_user_at'
        );
    }

    /**
     * REQ-031-006 — restore clears deleted_by_user_at and reactivates.
     */
    public function test_admin_restore_clears_marker_and_reactivates(): void
    {
        // Soft-remove first.
        $this->staff->update(['deleted_by_user_at' => now(), 'is_active' => 0]);

        $admin = $this->actingAsAdminOwner();
        $response = $admin->postJson('/api/admin/v1/vendor-admins/'.$this->staff->id.'/restore-account');

        $response->assertOk();
        $response->assertJsonPath('success', true);

        $restored = VendorAdmin::find($this->staff->id);
        $this->assertNull($restored->deleted_by_user_at, 'restore must clear deleted_by_user_at');
        $this->assertSame(1, (int) $restored->is_active, 'restore must reactivate is_active');
    }

    public function test_platform_cannot_remove_the_last_usable_vendor_owner(): void
    {
        $this->staff->update(['is_owner' => 1]);
        $this->actingAsAdminOwner()
            ->deleteJson('/api/admin/v1/vendor-admins/'.$this->staff->id)
            ->assertUnprocessable();

        $this->assertDatabaseHas('vendor_admins', [
            'id' => $this->staff->id,
            'is_owner' => 1,
            'deleted_by_user_at' => null,
        ]);
    }

    public function test_last_usable_owner_cannot_remove_their_own_account(): void
    {
        $this->withToken($this->ownerToken())->deleteJson('/api/vendor/v1/me/account')->assertForbidden();
        $this->assertNull($this->staff->fresh()->deleted_by_user_at);
    }

    public function test_owner_can_transfer_ownership_to_active_same_vendor_staff(): void
    {
        $token = $this->ownerToken();
        $replacement = VendorAdmin::factory()->forVendor($this->vendor->id)->create(['role_id' => $this->role->id]);
        $previousTokenVersion = (int) $this->staff->token_version;

        $this->withToken($token)
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->postJson('/api/vendor/v1/vendor-staff/'.$replacement->id.'/transfer-ownership')
            ->assertOk();

        $this->assertDatabaseHas('vendor_admins', ['id' => $replacement->id, 'is_owner' => 1]);
        $this->assertDatabaseHas('vendor_admins', ['id' => $this->staff->id, 'is_owner' => 0, 'token_version' => $previousTokenVersion + 1]);

        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/vendor/v1/auth/get-info')->assertUnauthorized();
    }

    public function test_owner_cannot_transfer_ownership_to_inactive_staff(): void
    {
        $replacement = VendorAdmin::factory()->forVendor($this->vendor->id)->inactive()->create(['role_id' => $this->role->id]);

        $this->withToken($this->ownerToken())
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id)
            ->postJson('/api/vendor/v1/vendor-staff/'.$replacement->id.'/transfer-ownership')
            ->assertForbidden();

        $this->assertDatabaseHas('vendor_admins', ['id' => $replacement->id, 'is_owner' => 0]);
        $this->assertDatabaseHas('vendor_admins', ['id' => $this->staff->id, 'is_owner' => 1]);
    }

    private function ownerToken(): string
    {
        // Promotion revokes prior sessions. Issue the owner's JWT after the change.
        $this->staff->update(['is_owner' => 1]);

        return Auth::guard('vendor-api')->tokenById($this->staff->id);
    }

    /**
     * Build an authenticated Platform Admin (admin-api) with the destroy/restore
     * permission. Uses a permission_type=all vendor role is wrong surface — the
     * admin surface gates on `permission:` keys checked against Admin::hasPermission.
     * Here we act as an Admin with the super role so all permission keys pass.
     */
    private function actingAsAdminOwner(): self
    {
        $adminModel = Admin::withoutGlobalScopes()->first();

        if (! $adminModel) {
            // Fall back to creating a minimal admin if none seeded.
            $role = Role::create([
                'permission_type' => 'all',
                'permissions' => null,
            ]);

            $adminModel = Admin::create([
                'name' => 'Platform Admin',
                'email' => 'platform-admin@example.test',
                'password' => 'Sup3rSecret!1',
                'role_id' => $role->id,
                'is_active' => 1,
            ]);
        }

        return $this->actingAs($adminModel, 'admin-api');
    }

    public function test_rejected_owner_demotion_rolls_back_the_promotion_and_session_versions(): void
    {
        $this->staff->update(['is_owner' => 1]);
        $replacement = VendorAdmin::factory()->forVendor($this->vendor->id)->create(['role_id' => $this->role->id]);
        $version = (int) $replacement->fresh()->token_version;
        $events = VendorAdmin::getEventDispatcher();
        VendorAdmin::setEventDispatcher(clone $events);
        try {
            VendorAdmin::updating(fn (VendorAdmin $admin): bool => ! $admin->is($this->staff));
            app(VendorAdminServiceInterface::class)->transferOwnership($this->staff, $replacement->id, $this->tenantA->id);
            $this->fail('The rejected demotion must abort the transfer.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('not saved', $e->getMessage());
        } finally {
            VendorAdmin::setEventDispatcher($events);
        }

        $this->assertFalse((bool) $replacement->fresh()->is_owner);
        $this->assertTrue((bool) $this->staff->fresh()->is_owner);
        $this->assertSame($version, (int) $replacement->fresh()->token_version);
    }

    public function test_rejected_invite_acceptance_never_creates_an_untracked_staff_account(): void
    {
        $invites = app(VendorAdminInviteServiceInterface::class);
        $invite = $invites->invite(['email' => 'invitee@example.test', 'role_id' => $this->role->id], $this->staff, $this->tenantA->id);
        $invite->update(['token_hash' => hash('sha256', 'invite-token')]);
        $accept = fn () => $invites->accept('invite-token', ['name' => 'New Staff', 'password' => 'VendorPass!42']);
        $events = VendorAdminInvite::getEventDispatcher();
        VendorAdminInvite::setEventDispatcher(clone $events);
        try {
            VendorAdminInvite::updating(static fn () => false);
            $accept();
            $this->fail('Invitation receipt was rejected.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('not saved', $e->getMessage());
        } finally {
            VendorAdminInvite::setEventDispatcher($events);
        }

        $this->assertDatabaseMissing('vendor_admins', ['email' => $invite->email]);
        $this->assertNull($invite->fresh()->accepted_at);
        $this->assertSame((int) $this->vendor->id, (int) $accept()->vendor_id);
        $this->assertNotNull($invite->fresh()->accepted_at);
    }
}
