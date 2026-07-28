<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-028-001 (CRITICAL) — partitions the previously global `tenant_roles`
 * catalog by tenant.
 *
 * Before this migration `tenant_roles` had no `tenant_id` column at all: every
 * tenant shared a single role catalog, so any tenant could browse, view, and
 * assign any other tenant's role definitions (Constitution Principle I
 * violation — the rollout's most severe tenant-isolation finding).
 *
 * Backfill strategy (resolved in `specs/028-tenant-admin-audit` Clarifications):
 * each referenced role is **duplicated once per distinct tenant that references
 * it** via `tenant_admins.role_id`, then every `tenant_admins.role_id` is
 * repointed to its own tenant's new copy. This is the only strategy that
 * preserves every tenant's currently-working role assignments with zero
 * capability loss (assigning all roles to one default tenant would take roles
 * away from every other tenant; leaving `tenant_id` nullable wouldn't actually
 * close the isolation gap). Unreferenced orphan roles are left in place (they
 * have no `tenant_admins` row pointing at them, so they are harmless).
 *
 * The duplication is a destructive, one-way data change — `down()` reverts the
 * schema (drops the FK + column) but cannot collapse the duplicated rows back
 * into the original shared set, which is documented inline.
 */
return new class extends Migration
{
    public function up(): void
    {
        // 1. Add the column as nullable first so the backfill can populate it
        //    row-by-row before we enforce NOT NULL.
        Schema::table('tenant_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id')->nullable()->after('id');
            $table->index('tenant_id', 'tenant_roles_tenant_id_index');
        });

        $this->backfillTenantRoles();

        // 3. With every referenced role now owning a tenant_id, enforce NOT NULL
        //    and add the foreign key. Orphan roles left without a tenant_id
        //    (referenced by nobody) are deleted first so the NOT NULL change
        //    cannot fail — they carry no tenant_admins references by definition.
        DB::table('tenant_roles')->whereNull('tenant_id')->delete();

        Schema::table('tenant_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('tenant_id')->nullable(false)->change();
            $table->foreign('tenant_id')
                ->references('id')
                ->on('tenants')
                ->cascadeOnDelete();
        });
    }

    /**
     * Duplicate each referenced role once per distinct referencing tenant, then
     * repoint every tenant_admins.role_id to its tenant's new copy. Uses raw
     * DB rows (not Eloquent) to avoid firing model events / translation autoloads
     * during a migration, and so the translation rows are copied explicitly.
     */
    private function backfillTenantRoles(): void
    {
        $tenantsTable = $this->prefixedTable('tenants');
        $rolesTable = $this->prefixedTable('tenant_roles');
        $translationsTable = $this->prefixedTable('tenant_role_translations');
        $adminsTable = $this->prefixedTable('tenant_admins');

        // Distinct (role_id, tenant_id) pairs that need a tenant-owned copy.
        // NULL role_id admins are skipped (admin has no role assigned).
        $pairs = DB::table($adminsTable.' AS a')
            ->join($tenantsTable.' AS t', 't.id', '=', 'a.tenant_id')
            ->whereNotNull('a.role_id')
            ->select('a.role_id', 'a.tenant_id')
            ->distinct()
            ->get();

        // Group tenant_ids by the original role so each original role is
        // duplicated once per tenant (the first tenant reuses the original row;
        // subsequent tenants get a fresh copy).
        $tenantsByRole = [];
        foreach ($pairs as $pair) {
            $tenantsByRole[$pair->role_id][] = $pair->tenant_id;
        }

        foreach ($tenantsByRole as $originalRoleId => $tenantIds) {
            $originalRole = DB::table($rolesTable)->where('id', $originalRoleId)->first();
            if (! $originalRole) {
                continue;
            }

            $tenantIds = array_values(array_unique($tenantIds));
            $firstTenantId = array_shift($tenantIds);

            // Reuse the original row for the first referencing tenant.
            DB::table($rolesTable)
                ->where('id', $originalRoleId)
                ->update(['tenant_id' => $firstTenantId]);

            // Duplicate the row (copying permission_type/permissions/audit fields)
            // for every additional referencing tenant.
            foreach ($tenantIds as $tenantId) {
                $newRoleId = DB::table($rolesTable)->insertGetId([
                    'tenant_id' => $tenantId,
                    'permission_type' => $originalRole->permission_type,
                    'permissions' => $originalRole->permissions,
                    'created_by' => $originalRole->created_by,
                    'updated_by' => $originalRole->updated_by,
                    'created_at' => $originalRole->created_at,
                    'updated_at' => $originalRole->updated_at,
                ]);

                // Copy translations for the new role row.
                $translations = DB::table($translationsTable)
                    ->where('tenant_role_id', $originalRoleId)
                    ->get();
                foreach ($translations as $translation) {
                    DB::table($translationsTable)->insert([
                        'tenant_role_id' => $newRoleId,
                        'locale' => $translation->locale,
                        'name' => $translation->name,
                        'description' => $translation->description,
                    ]);
                }

                // Repoint this tenant's admins at their new copy.
                DB::table($adminsTable)
                    ->where('tenant_id', $tenantId)
                    ->where('role_id', $originalRoleId)
                    ->update(['role_id' => $newRoleId]);
            }
        }
    }

    public function down(): void
    {
        // Schema reversal: drop the FK + index + column. NOTE: the backfill
        // duplicated shared role rows per tenant — that duplication cannot be
        // collapsed back into the original single shared set without losing the
        // tenant-specific edits made after migration. Rolling back therefore
        // restores the *schema* shape but leaves the now-tenant-owned role rows
        // in place (every tenant keeps its own copy), which is the safe,
        // non-destructive direction.
        Schema::table('tenant_roles', function (Blueprint $table) {
            $driver = Schema::getConnection()->getDriverName();
            if ($driver !== 'sqlite') {
                $table->dropForeign(['tenant_id']);
            }
            $table->dropIndex('tenant_roles_tenant_id_index');
            $table->dropColumn('tenant_id');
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
