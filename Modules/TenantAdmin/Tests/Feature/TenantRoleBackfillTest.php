<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-028-001 (CRITICAL) / US1 — verifies the `tenant_roles` tenant-partition
 * backfill migration (`2026_07_28_000000_add_tenant_id_to_tenant_roles_table`).
 *
 * Constitution Principle I (Tenant Isolation): before this audit `tenant_roles`
 * was a global, unpartitioned catalog shared by every tenant. The migration
 * duplicates each referenced role once per distinct referencing tenant and
 * repoints every `tenant_admins.role_id` to its own tenant's copy — the only
 * strategy that closes the isolation gap without taking any tenant's currently
 * working role assignment away (resolved in the spec's Clarifications).
 *
 * These tests seed a pre-migration fixture (shared role referenced by several
 * tenants), run the migration, and assert the post-migration invariants:
 *   - every `TenantAdmin.role_id` still resolves to a role with identical
 *     permission_type/permissions;
 *   - that role now belongs to the admin's own tenant;
 *   - no tenant lost the capability it had before.
 *
 * NOTE: per the human override in `prompt.md`, this test file is **written but
 * not executed** — it exists for a later human run.
 */
class TenantRoleBackfillTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Build the pre-migration fixture shape: one shared role (no tenant_id
     * column yet), referenced by admins in three different tenants.
     */
    private function seedSharedRoleFixture(): TenantRole
    {
        // Three tenants.
        $tenants = collect([
            Tenant::create([
                'code' => 'TENANT_A',
                'email' => 'a@example.test',
                'phone' => '+1000000001',
                'is_active' => 1,
            ]),
            Tenant::create([
                'code' => 'TENANT_B',
                'email' => 'b@example.test',
                'phone' => '+1000000002',
                'is_active' => 1,
            ]),
            Tenant::create([
                'code' => 'TENANT_C',
                'email' => 'c@example.test',
                'phone' => '+1000000003',
                'is_active' => 1,
            ]),
        ]);

        // A shared role (mirrors the pre-migration global catalog row).
        $sharedRole = TenantRole::forceCreate([
            'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['tenant-admins.show', 'tenant-admins.create'],
        ]);
        $sharedRole->translateOrNew('en')->name = 'Shared Manager';
        $sharedRole->translateOrNew('en')->description = 'Pre-partition shared role';
        $sharedRole->save();

        // One admin per tenant referencing the shared role. One tenant (A) has
        // two admins on the same role to confirm multi-admin-per-tenant works.
        foreach ([
            ['tenant' => $tenants[0], 'email' => 'a1@example.test', 'phone' => '+2000000001'],
            ['tenant' => $tenants[0], 'email' => 'a2@example.test', 'phone' => '+2000000002'],
            ['tenant' => $tenants[1], 'email' => 'b1@example.test', 'phone' => '+2000000003'],
            ['tenant' => $tenants[2], 'email' => 'c1@example.test', 'phone' => '+2000000004'],
        ] as $row) {
            TenantAdmin::create([
                'tenant_id' => $row['tenant']->id,
                'role_id' => $sharedRole->id,
                'name' => 'Admin '.$row['email'],
                'username' => str_replace('@example.test', '', $row['email']),
                'email' => $row['email'],
                'phone' => $row['phone'],
                'password' => 'Sup3rSecret!1',
                'is_active' => 1,
            ]);
        }

        return $sharedRole->fresh();
    }

    /**
     * Drop the tenant_id column to recreate the pre-migration schema shape, so
     * the migration can be exercised against a genuine "before" state.
     */
    private function revertToPreMigrationShape(): void
    {
        $driver = DB::connection()->getDriverName();
        if ($driver !== 'sqlite') {
            try {
                DB::statement('ALTER TABLE tenant_roles DROP FOREIGN KEY tenant_roles_tenant_id_foreign');
            } catch (\Throwable) {
                // FK may not exist; ignore.
            }
        }
        DB::statement('ALTER TABLE tenant_roles DROP INDEX tenant_roles_tenant_id_index');
        DB::statement('ALTER TABLE tenant_roles DROP COLUMN tenant_id');
    }

    /**
     * Scenario 2 — backfill correctness: every referencing admin's role still
     * resolves to an equivalent role, now owned by its own tenant.
     */
    public function test_backfill_preserves_every_admins_role_and_partitions_by_tenant(): void
    {
        $sharedRole = $this->seedSharedRoleFixture();
        $originalPermissionType = $sharedRole->permission_type;
        $originalPermissions = $sharedRole->permissions;

        // Reset every tenant_admins.role_id back to the shared role and drop
        // the column, recreating the pre-migration state, then run the
        // migration against it.
        DB::table('tenant_admins')->update(['role_id' => $sharedRole->id]);
        $this->revertToPreMigrationShape();

        // Capture the (admin_id, tenant_id) pairs we expect to keep working.
        $before = DB::table('tenant_admins')
            ->select('id', 'tenant_id', 'role_id')
            ->get();

        // Run the migration under test.
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        // Every admin still resolves to a role with identical permissions.
        foreach ($before as $adminRow) {
            $resolvedRole = TenantRole::withoutGlobalScopes()->find($adminRow->role_id);
            // After backfill the admin's role_id may have been repointed to a
            // new copy — re-read the admin to get the post-migration pointer.
            $postAdmin = TenantAdmin::find($adminRow->id);
            $this->assertNotNull($postAdmin, "Admin {$adminRow->id} missing after migration");
            $this->assertNotNull($postAdmin->role_id, "Admin {$adminRow->id} lost its role_id");

            $role = TenantRole::withoutGlobalScopes()->find($postAdmin->role_id);
            $this->assertNotNull($role, "Admin {$adminRow->id} points at a missing role");
            $this->assertSame($originalPermissionType, $role->permission_type, "Permission type drifted for admin {$adminRow->id}");
            $this->assertEquals($originalPermissions, $role->permissions, "Permissions drifted for admin {$adminRow->id}");
            $this->assertSame((int) $adminRow->tenant_id, (int) $role->tenant_id, "Role for admin {$adminRow->id} not owned by its tenant");
        }

        // No tenant lost the capability: each of the three tenants has its own
        // copy of the role now (3 distinct tenant-owned rows for one original).
        $tenantOwnedCopies = TenantRole::withoutGlobalScopes()
            ->where('permission_type', $originalPermissionType)
            ->whereIn('tenant_id', $before->pluck('tenant_id')->unique())
            ->get();
        $this->assertCount(3, $tenantOwnedCopies->pluck('tenant_id')->unique(), 'Each referencing tenant should have its own role copy');
    }

    /**
     * Post-migration schema invariant: tenant_roles.tenant_id is NOT NULL.
     */
    public function test_tenant_roles_tenant_id_is_non_nullable_after_migration(): void
    {
        $this->seedSharedRoleFixture();
        $this->revertToPreMigrationShape();
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        // Inserting a role without a tenant_id should fail at the DB layer.
        $this->expectException(QueryException::class);
        DB::table('tenant_roles')->insert([
            'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            'permissions' => null,
            // tenant_id intentionally omitted — NOT NULL constraint must reject.
        ]);
    }
}
