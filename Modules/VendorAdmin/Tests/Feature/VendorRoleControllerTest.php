<?php

declare(strict_types=1);

namespace Modules\VendorAdmin\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Tenant\App\Models\Tenant;
use Modules\Vendor\App\Enums\TenantVendorStatus;
use Modules\Vendor\App\Models\TenantVendor;
use Modules\Vendor\App\Models\Vendor;
use Modules\VendorAdmin\App\Contracts\VendorAdminInviteServiceInterface;
use Modules\VendorAdmin\App\Contracts\VendorRoleServiceInterface;
use Modules\VendorAdmin\App\Exceptions\VendorAdminPrivilegeDeniedException;
use Modules\VendorAdmin\App\Models\VendorAdmin;
use Modules\VendorAdmin\App\Models\VendorRole;
use Modules\VendorAdmin\App\Services\VendorRoleService;
use Tests\TestCase;

/**
 * REQ-031-002 (CRITICAL) / REQ-031-003 (CRITICAL) / US2 — vendor-portal role
 * isolation + the `vendor_roles` vendor-partition backfill migration.
 *
 * Constitution Principle I: before `specs/031-vendor-admin-audit`, `vendor_roles`
 * was a global, unpartitioned catalog shared by every vendor. The migration
 * (`2026_07_29_000000_add_vendor_id_to_vendor_roles_table`) duplicates each
 * referenced role once per distinct referencing vendor and repoints every
 * `vendor_admins.role_id` to its own vendor's copy — the only strategy that
 * closes the isolation gap without taking any vendor's currently-working role
 * assignment away (resolved in the spec's Clarifications, mirroring
 * `specs/028-tenant-admin-audit` exactly).
 *
 * These tests cover:
 *   - backfill correctness (every VendorAdmin.role_id still resolves to a role
 *     with identical permission_type/permissions, now owned by its vendor);
 *   - the NOT NULL post-migration invariant;
 *   - vendor-portal role list/dropdown/show isolation (404 cross-vendor).
 *
 * NOTE: per the human override in `prompt.md`, this test file is **written but
 * not executed** — it exists for a later human run.
 */
class VendorRoleControllerTest extends TestCase
{
    use RefreshDatabase;

    private Vendor $vendorA;

    private Vendor $vendorB;

    private VendorRole $roleA;

    private VendorRole $roleB;

    private VendorAdmin $adminA;

    private Tenant $tenantA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendorA = Vendor::create([
            'slug' => 'vendor-a',
            'email' => 'vendor-a@example.test',
            'phone' => '+1000000401',
            'is_active' => 1,
        ]);
        $this->vendorB = Vendor::create([
            'slug' => 'vendor-b',
            'email' => 'vendor-b@example.test',
            'phone' => '+1000000402',
            'is_active' => 1,
        ]);

        // Each vendor has its own role (post-REQ-031-002 partitioning).
        $this->roleA = VendorRole::create([
            'vendor_id' => $this->vendorA->id,
            'permission_type' => 'all',
        ]);
        $this->roleB = VendorRole::create([
            'vendor_id' => $this->vendorB->id,
            'permission_type' => 'all',
        ]);

        $this->adminA = VendorAdmin::create([
            'vendor_id' => $this->vendorA->id,
            'role_id' => $this->roleA->id,
            'name' => 'Vendor A Admin',
            'email' => 'va-a@example.test',
            'password' => 'Sup3rSecret!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);

        // Vendor-portal requests are dual-scoped: vendor_id (auth) + an approved
        // tenant workspace (X-Tenant-ID). Approve a workspace for Vendor A.
        $this->tenantA = Tenant::create([
            'code' => 'VROL_TENANT_A',
            'email' => 'vrol-a@example.test',
            'phone' => '+1000000403',
            'is_active' => 1,
        ]);
        TenantVendor::create([
            'tenant_id' => $this->tenantA->id,
            'vendor_id' => $this->vendorA->id,
            'status' => TenantVendorStatus::APPROVED->value,
        ]);
    }

    /**
     * Helper: act as Vendor A's admin against the portal (with the approved
     * workspace header the shared middleware requires).
     */
    private function asVendorA(): self
    {
        return $this->actingAs($this->adminA, 'vendor-api')
            ->withHeader('X-Tenant-ID', (string) $this->tenantA->id);
    }

    public function test_guest_can_reach_invite_token_validation_without_a_workspace(): void
    {
        $this->postJson('/api/vendor/v1/vendor-staff/invites/accept', [])->assertUnprocessable();
    }

    public function test_vendor_errors_keep_missing_records_and_assigned_roles_distinct_in_arabic(): void
    {
        $this->asVendorA()->withHeader('Accept-Language', 'ar');
        $missing = __('basemodule::app.not-found', [], 'ar');
        $this->getJson('/api/vendor/v1/vendor-roles/'.$this->roleB->id)->assertNotFound()
            ->assertJsonPath('statusCode', 404)->assertJsonPath('message', $missing);
        $this->postJson('/api/vendor/v1/vendor-staff/invites/999999/resend')->assertNotFound()
            ->assertJsonPath('statusCode', 404)->assertJsonPath('message', $missing);
        $this->deleteJson('/api/vendor/v1/vendor-roles/'.$this->roleA->id)->assertUnprocessable()
            ->assertJsonPath('message', __('vendoradmin::app.vendor.vendor_roles.cannot-delete-assigned-role', [], 'ar'));
        self::assertNotNull($this->roleA->fresh());
    }

    public function test_vendor_errors_hide_unexpected_role_and_invitation_failures(): void
    {
        $failure = new \RuntimeException('Database field not found: private-fixture');
        $this->mock(VendorRoleServiceInterface::class)->shouldReceive('findOneById')->once()->andThrow($failure);
        $this->mock(VendorAdminInviteServiceInterface::class)->shouldReceive('invite')->once()->andThrow($failure);
        $this->asVendorA();
        $this->getJson('/api/vendor/v1/vendor-roles/'.$this->roleA->id)->assertStatus(500)
            ->assertJsonPath('statusCode', 500)->assertJsonPath('success', false)
            ->assertJsonPath('message', __('basemodule::app.something-went-wrong'))->assertDontSee('private-fixture');
        $this->postJson('/api/vendor/v1/vendor-staff/invites', ['email' => 'invited@example.test'])
            ->assertStatus(500)->assertJsonPath('statusCode', 500)->assertJsonPath('success', false)
            ->assertJsonPath('message', __('basemodule::app.something-went-wrong'))->assertDontSee('private-fixture');
    }

    public function test_vendor_errors_keep_invalid_tokens_actionable_for_guests(): void
    {
        $this->postJson('/api/vendor/v1/vendor-staff/invites/accept', $this->acceptance())->assertUnprocessable()
            ->assertJsonPath('message', __('vendoradmin::app.vendor.vendor_staff.invite.invalid-token'));
    }

    public function test_vendor_errors_hide_unexpected_guest_invite_failures(): void
    {
        $this->mock(VendorAdminInviteServiceInterface::class)->shouldReceive('accept')->once()
            ->andThrow(new \RuntimeException('Database error: private-fixture'));
        $this->postJson('/api/vendor/v1/vendor-staff/invites/accept', $this->acceptance())
            ->assertStatus(500)->assertJsonPath('statusCode', 500)->assertJsonPath('success', false)
            ->assertJsonPath('message', __('basemodule::app.something-went-wrong'))->assertDontSee('private-fixture');
    }

    public function test_vendor_errors_keep_grant_denials_private_for_invitation_recipients(): void
    {
        $denied = new VendorAdminPrivilegeDeniedException(__('vendoradmin::app.vendor.vendor_staff.privilege-actor-required'));
        $invites = $this->mock(VendorAdminInviteServiceInterface::class);
        $invites->shouldReceive('accept')->once()->andThrow($denied);
        $invites->shouldReceive('resend')->once()->andThrow($denied);

        $this->postJson('/api/vendor/v1/vendor-staff/invites/accept', $this->acceptance())->assertUnprocessable()
            ->assertJsonPath('message', __('vendoradmin::app.vendor.vendor_staff.invite.grant-changed'));
        $this->asVendorA()->postJson('/api/vendor/v1/vendor-staff/invites/1/resend')->assertForbidden()
            ->assertJsonPath('message', __('vendoradmin::app.vendor.vendor_staff.privilege-actor-required'));
    }

    private function acceptance(): array
    {
        return [
            'token' => 'invalid-fixture', 'name' => 'Invite Recipient',
            'password' => 'Example123!', 'password_confirmation' => 'Example123!',
        ];
    }

    public function test_editing_role_grants_invalidates_sessions_for_assigned_staff(): void
    {
        $role = VendorRole::create([
            'vendor_id' => $this->vendorA->id,
            'permission_type' => 'custom',
            'permissions' => ['my-vendor.show'],
        ]);
        $staff = VendorAdmin::factory()->forVendor($this->vendorA->id)->create(['role_id' => $role->id]);
        $previousTokenVersion = (int) $staff->refresh()->token_version;
        $token = Auth::guard('vendor-api')->tokenById($staff->id);

        app(VendorRoleService::class)->updateOne([
            'permission_type' => 'custom',
            'permissions' => ['vendor-staff.show'],
        ], $role->id, $this->adminA);

        $this->assertSame($previousTokenVersion + 1, (int) $staff->fresh()->token_version);
        $this->assertTrue($staff->fresh()->hasPermission('vendor-staff.show'));
        $this->assertFalse($staff->fresh()->hasPermission('my-vendor.show'));
        $this->withToken($token)->getJson('/api/vendor/v1/auth/get-info')->assertUnauthorized();
    }

    public function test_vendor_staff_invites_are_not_matched_as_a_staff_id(): void
    {
        $this->asVendorA()
            ->getJson('/api/vendor/v1/vendor-staff/invites')
            ->assertOk();
    }

    // ---------------------------------------------------------------
    // REQ-031-003 — vendor-portal list/dropdown/show isolation
    // ---------------------------------------------------------------

    /**
     * 200 — index returns only the acting vendor's roles.
     */
    public function test_vendor_index_returns_only_own_roles(): void
    {
        $response = $this->asVendorA()->getJson('/api/vendor/v1/vendor-roles');

        $response->assertOk();
        $ids = collect($response->json('data.data'))->pluck('id')->all();
        $this->assertContains($this->roleA->id, $ids, 'Own role should be visible');
        $this->assertNotContains($this->roleB->id, $ids, 'Foreign-vendor role must not appear');
    }

    /**
     * 200 — dropdown is scoped to the acting vendor.
     */
    public function test_vendor_dropdown_returns_only_own_roles(): void
    {
        $response = $this->asVendorA()->getJson('/api/vendor/v1/vendor-roles/list-dropdown');

        $response->assertOk();
        $ids = collect($response->json('data.data'))->pluck('id')->all();
        $this->assertNotContains($this->roleB->id, $ids, 'Foreign-vendor role must not appear in dropdown');
    }

    /**
     * 404 — show on a foreign-vendor role returns 404, never 403.
     */
    public function test_vendor_show_on_foreign_role_returns_404(): void
    {
        $response = $this->asVendorA()->getJson('/api/vendor/v1/vendor-roles/'.$this->roleB->id);

        $response->assertNotFound();
        $response->assertJsonPath('statusCode', 404);
    }

    /**
     * 200 — show on the acting vendor's own role succeeds.
     */
    public function test_vendor_show_on_own_role_succeeds(): void
    {
        $response = $this->asVendorA()->getJson('/api/vendor/v1/vendor-roles/'.$this->roleA->id);

        $response->assertOk();
        $response->assertJsonPath('data.id', $this->roleA->id);
    }

    /**
     * 401 — unauthenticated request is rejected by auth:vendor-api.
     */
    public function test_unauthenticated_request_is_rejected(): void
    {
        $this->getJson('/api/vendor/v1/vendor-roles')->assertUnauthorized();
    }

    // ---------------------------------------------------------------
    // REQ-031-002 — backfill migration correctness
    // ---------------------------------------------------------------

    /**
     * Build the pre-migration fixture shape: one shared role (no vendor_id
     * column yet), referenced by admins in three different vendors.
     */
    private function seedSharedRoleFixture(): VendorRole
    {
        $vendors = collect([
            Vendor::create(['slug' => 'vb', 'email' => 'vb@example.test', 'phone' => '+1000000411', 'is_active' => 1]),
            Vendor::create(['slug' => 'vc', 'email' => 'vc@example.test', 'phone' => '+1000000412', 'is_active' => 1]),
            Vendor::create(['slug' => 'vd', 'email' => 'vd@example.test', 'phone' => '+1000000413', 'is_active' => 1]),
        ]);

        // A shared role (mirrors the pre-migration global catalog row).
        $sharedRole = VendorRole::forceCreate([
            'permission_type' => 'custom',
            'permissions' => ['vendor-staff.show', 'vendor-staff.create'],
        ]);

        // One admin per vendor referencing the shared role. Vendor B has two
        // admins on the same role to confirm multi-admin-per-vendor works.
        foreach ([
            ['vendor' => $vendors[0], 'email' => 'b1@example.test'],
            ['vendor' => $vendors[0], 'email' => 'b2@example.test'],
            ['vendor' => $vendors[1], 'email' => 'c1@example.test'],
            ['vendor' => $vendors[2], 'email' => 'd1@example.test'],
        ] as $row) {
            VendorAdmin::create([
                'vendor_id' => $row['vendor']->id,
                'role_id' => $sharedRole->id,
                'name' => 'Admin '.$row['email'],
                'email' => $row['email'],
                'password' => 'Sup3rSecret!1',
                'is_active' => 1,
                'blocked' => 0,
            ]);
        }

        return $sharedRole->fresh();
    }

    /**
     * Drop the vendor_id column to recreate the pre-migration schema shape, so
     * the migration can be exercised against a genuine "before" state.
     */
    /**
     * Re-run the `add_vendor_id_to_vendor_roles_table` migration's `up()`
     * directly against the reverted schema.
     *
     * `RefreshDatabase` already runs every migration once (including this
     * one) before each test, so its row is present in the `migrations`
     * table — a subsequent `php artisan migrate` call is a no-op even after
     * `revertToPreMigrationShape()` drops the column back out. Loading the
     * migration file and invoking `up()` directly exercises the exact same
     * backfill code the real migration runs, without needing to fake a
     * rollback of migration bookkeeping.
     */
    private function runVendorIdBackfillMigration(): void
    {
        $migration = require base_path('Modules/VendorAdmin/Database/migrations/2026_07_29_000000_add_vendor_id_to_vendor_roles_table.php');
        $migration->up();
    }

    private function revertToPreMigrationShape(): void
    {
        Schema::table('vendor_roles', function (Blueprint $table) {
            // Unlike a real migration rollback, SQLite's column drop rebuilds
            // the whole table, so the inline FK must be dropped here too
            // (regardless of driver) or the rebuild fails referencing the
            // about-to-be-removed column.
            $table->dropForeign(['vendor_id']);
            $table->dropIndex('vendor_roles_vendor_id_index');
            $table->dropColumn('vendor_id');
        });
    }

    /**
     * Scenario 2 — backfill correctness: every referencing admin's role still
     * resolves to an equivalent role, now owned by its own vendor.
     */
    public function test_backfill_preserves_every_admins_role_and_partitions_by_vendor(): void
    {
        // Recreate the pre-migration schema shape first so the shared-role
        // fixture below can be inserted without a vendor_id (the column
        // doesn't exist yet at this point, mirroring the real pre-migration
        // state).
        $this->revertToPreMigrationShape();
        $sharedRole = $this->seedSharedRoleFixture();
        $originalPermissionType = $sharedRole->permission_type;
        $originalPermissions = $sharedRole->permissions;

        // Reset every vendor_admins.role_id back to the shared role.
        DB::table('vendor_admins')->update(['role_id' => $sharedRole->id]);

        // Capture the (admin_id, vendor_id) pairs we expect to keep working.
        $before = DB::table('vendor_admins')
            ->select('id', 'vendor_id', 'role_id')
            ->get();

        // Run the migration under test.
        $this->runVendorIdBackfillMigration();

        // Every admin still resolves to a role with identical permissions, now
        // owned by its own vendor (role_id may have been repointed to a copy).
        foreach ($before as $adminRow) {
            $postAdmin = VendorAdmin::find($adminRow->id);
            $this->assertNotNull($postAdmin, "Admin {$adminRow->id} missing after migration");
            $this->assertNotNull($postAdmin->role_id, "Admin {$adminRow->id} lost its role_id");

            $role = VendorRole::find($postAdmin->role_id);
            $this->assertNotNull($role, "Admin {$adminRow->id} points at a missing role");
            $this->assertSame($originalPermissionType, $role->permission_type, "Permission type drifted for admin {$adminRow->id}");
            $this->assertEquals($originalPermissions, $role->permissions, "Permissions drifted for admin {$adminRow->id}");
            $this->assertSame((int) $adminRow->vendor_id, (int) $role->vendor_id, "Role for admin {$adminRow->id} not owned by its vendor");
        }

        // No vendor lost the capability: each of the four vendors referencing
        // the shared role (setUp()'s vendorA, plus the fixture's vb/vc/vd) has
        // its own copy of the role now — one distinct vendor-owned row per
        // referencing vendor for the single original.
        $vendorOwnedCopies = VendorRole::where('permission_type', $originalPermissionType)
            ->whereIn('vendor_id', $before->pluck('vendor_id')->unique())
            ->get();
        $this->assertCount(4, $vendorOwnedCopies->pluck('vendor_id')->unique(), 'Each referencing vendor should have its own role copy');
    }

    /**
     * Post-migration schema invariant: vendor_roles.vendor_id is NOT NULL.
     */
    public function test_vendor_roles_vendor_id_is_non_nullable_after_migration(): void
    {
        $this->revertToPreMigrationShape();
        $this->seedSharedRoleFixture();
        $this->runVendorIdBackfillMigration();

        // Inserting a role without a vendor_id should fail at the DB layer.
        $this->expectException(QueryException::class);
        DB::table('vendor_roles')->insert([
            'permission_type' => 'all',
            'permissions' => null,
            // vendor_id intentionally omitted — NOT NULL constraint must reject.
        ]);
    }
}
