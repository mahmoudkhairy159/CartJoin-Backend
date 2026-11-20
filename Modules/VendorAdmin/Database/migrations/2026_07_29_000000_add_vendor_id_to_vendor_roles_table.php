<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-031-002 (CRITICAL) — partitions the previously global `vendor_roles`
 * catalog by vendor (Constitution Principle I).
 *
 * Before this migration `vendor_roles` had no `vendor_id` column at all: every
 * vendor shared a single role catalog, so any vendor admin could browse, view,
 * and select any other vendor's role definitions via the read-only vendor-portal
 * endpoints (`vendor-roles` index/listDropdown/show). The Admin-surface full
 * CRUD is within Platform Admin's legitimate global authority, but the vendor
 * portal leaking cross-vendor role definitions is an isolation violation.
 *
 * Backfill strategy (resolved in `specs/031-vendor-admin-audit` Clarifications,
 * identical to `specs/028-tenant-admin-audit`'s resolution for `tenant_roles`):
 * each referenced role is **duplicated once per distinct vendor that references
 * it** via `vendor_admins.role_id`, then every `vendor_admins.role_id` is
 * repointed to its own vendor's new copy. This is the only strategy that
 * preserves every vendor's currently-working role assignments with zero
 * capability loss. Unreferenced orphan roles are left in place (they have no
 * `vendor_admins` row pointing at them, so they are harmless) until the NOT NULL
 * sweep deletes them.
 *
 * `vendor_roles` has no translations table (unlike `tenant_roles`), so this
 * backfill copies only the base row — no translation rows to duplicate.
 *
 * The duplication is a destructive, one-way data change — `down()` reverts the
 * schema (drops the FK + column) but cannot collapse the duplicated rows back
 * into the original shared set, which is documented inline (mirrors 028).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('vendor_roles', 'vendor_id')) {
            return;
        }

        // Add the column as nullable first so the backfill can populate it
        //    row-by-row before we enforce NOT NULL.
        Schema::table('vendor_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('vendor_id')->nullable()->after('id');
            $table->index('vendor_id', 'vendor_roles_vendor_id_index');
        });

        $this->backfillVendorRoles();

        // With every referenced role now owning a vendor_id, enforce NOT NULL
        //    and add the foreign key. Orphan roles left without a vendor_id
        //    (referenced by nobody) are deleted first so the NOT NULL change
        //    cannot fail — they carry no vendor_admins references by definition.
        DB::table('vendor_roles')->whereNull('vendor_id')->delete();

        Schema::table('vendor_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('vendor_id')->nullable(false)->change();
            $table->foreign('vendor_id')
                ->references('id')
                ->on('vendors')
                ->cascadeOnDelete();
        });
    }

    /**
     * Duplicate each referenced role once per distinct referencing vendor, then
     * repoint every vendor_admins.role_id to its vendor's new copy. Uses raw
     * DB rows (not Eloquent) to avoid firing model events during a migration.
     */
    private function backfillVendorRoles(): void
    {
        $vendorsTable = $this->prefixedTable('vendors');
        $rolesTable = $this->prefixedTable('vendor_roles');
        $adminsTable = $this->prefixedTable('vendor_admins');

        // Distinct (role_id, vendor_id) pairs that need a vendor-owned copy.
        // NULL role_id admins are skipped (admin has no role assigned).
        $pairs = DB::table($adminsTable.' AS a')
            ->join($vendorsTable.' AS v', 'v.id', '=', 'a.vendor_id')
            ->whereNotNull('a.role_id')
            ->select('a.role_id', 'a.vendor_id')
            ->distinct()
            ->get();

        // Group vendor_ids by the original role so each original role is
        // duplicated once per vendor (the first vendor reuses the original row;
        // subsequent vendors get a fresh copy).
        $vendorsByRole = [];
        foreach ($pairs as $pair) {
            $vendorsByRole[$pair->role_id][] = $pair->vendor_id;
        }

        foreach ($vendorsByRole as $originalRoleId => $vendorIds) {
            $originalRole = DB::table($rolesTable)->where('id', $originalRoleId)->first();
            if (! $originalRole) {
                continue;
            }

            $vendorIds = array_values(array_unique($vendorIds));
            $firstVendorId = array_shift($vendorIds);

            // Reuse the original row for the first referencing vendor.
            DB::table($rolesTable)
                ->where('id', $originalRoleId)
                ->update(['vendor_id' => $firstVendorId]);

            // Duplicate the row (copying permission_type/permissions/audit fields)
            // for every additional referencing vendor.
            foreach ($vendorIds as $vendorId) {
                $newRoleId = DB::table($rolesTable)->insertGetId([
                    'vendor_id' => $vendorId,
                    'permission_type' => $originalRole->permission_type,
                    'permissions' => $originalRole->permissions,
                    'created_by' => $originalRole->created_by,
                    'updated_by' => $originalRole->updated_by,
                    'created_at' => $originalRole->created_at,
                    'updated_at' => $originalRole->updated_at,
                ]);

                // Repoint this vendor's admins at their new copy.
                DB::table($adminsTable)
                    ->where('vendor_id', $vendorId)
                    ->where('role_id', $originalRoleId)
                    ->update(['role_id' => $newRoleId]);
            }
        }
    }

    public function down(): void
    {
        // Schema reversal: drop the FK + index + column. NOTE: the backfill
        // duplicated shared role rows per vendor — that duplication cannot be
        // collapsed back into the original single shared set without losing the
        // vendor-specific edits made after migration. Rolling back therefore
        // restores the *schema* shape but leaves the now-vendor-owned role rows
        // in place (every vendor keeps its own copy), which is the safe,
        // non-destructive direction (mirrors 028).
        Schema::table('vendor_roles', function (Blueprint $table) {
            $driver = Schema::getConnection()->getDriverName();
            if ($driver !== 'sqlite') {
                $table->dropForeign(['vendor_id']);
            }
            $table->dropIndex('vendor_roles_vendor_id_index');
            $table->dropColumn('vendor_id');
        });
    }

    /**
     * Resolve the configured table prefix so this migration works whether or
     * not the installation uses one.
     */
    private function prefixedTable(string $name): string
    {
        return config('database.connections.'.config('database.default').'.prefix', '').$name;
    }
};
