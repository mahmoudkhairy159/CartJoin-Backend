<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Imports\TenantAdminsImportPreview;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

/**
 * REQ-028-004 (CRITICAL) / US3 — bulk import's existing-record match
 * (`findExistingTenantAdmin()`) must only match within the importing tenant.
 *
 * Constitution Principle I (Tenant Isolation): before this audit the import
 * matched by email/username/phone with no tenant filter, even though
 * tenant_admins uniqueness is composite-per-tenant — so an import run by
 * tenant A could match and **update** tenant B's admin record
 * (role_id/is_active/blocked/password) with no ownership check. Per the
 * Clarifications resolution, a foreign-tenant match is now treated as "no
 * existing record" → a new tenant-scoped row is created, never an update of
 * the other tenant's admin.
 *
 * This test uses the dry-run preview importer to exercise the
 * create-vs-update decision without dispatching a queued job.
 *
 * NOTE: per the human override in `prompt.md`, this test file is **written but
 * not executed** — it exists for a later human run.
 */
class TenantAdminImportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Scenario 3 — importing a row whose email matches another tenant's admin
     * creates a new record for the importing tenant; the other tenant's admin
     * is byte-for-byte unchanged.
     */
    public function test_cross_tenant_email_match_creates_new_record_and_leaves_other_tenant_untouched(): void
    {
        [$tenantA, $tenantB] = $this->twoTenants();
        $roleB = $this->createRole($tenantB);
        $roleA = $this->createRole($tenantA);

        // Tenant B already has an admin with this email.
        $tenantBAdmin = TenantAdmin::create([
            'tenant_id' => $tenantB->id,
            'role_id' => $roleB->id,
            'name' => 'Tenant B Original',
            'username' => 'shared_user',
            'email' => 'shared@example.test',
            'phone' => '+3000000001',
            'password' => 'OriginalPass!1',
            'is_active' => 1,
            'blocked' => 0,
        ]);
        $originalHash = $tenantBAdmin->fresh()->password;
        $originalRoleId = $tenantBAdmin->role_id;
        $originalActive = $tenantBAdmin->is_active;

        // Tenant A imports a row with the SAME email — should create a new
        // tenant-A admin, NOT mutate tenant B's row.
        $import = new TenantAdminsImportPreview(chunkSize: 100, tenantId: $tenantA->id, override: true);
        $rows = collect([[
            'role_id' => (string) $roleA->id,
            'name' => 'Tenant A New Admin',
            'email' => 'shared@example.test',
            'phone' => '+3000000002',
            'password' => 'DifferentPass!2',
            'status' => '1',
        ]]);
        $import->collection($rows);

        $stats = $import->getStats();
        $this->assertSame(1, $stats['created'], 'Import should create a new record for tenant A');
        $this->assertSame(0, $stats['updated'], 'Import must not update tenant B\'s record');

        // Tenant A now has its own admin with that email.
        $tenantAAdmin = TenantAdmin::where('tenant_id', $tenantA->id)
            ->where('email', 'shared@example.test')
            ->first();
        $this->assertNotNull($tenantAAdmin, 'Tenant A should have a new admin with the shared email');

        // Tenant B's admin is completely unchanged.
        $tenantBAdminAfter = $tenantBAdmin->fresh();
        $this->assertSame($originalHash, $tenantBAdminAfter->password, 'Tenant B password must not change');
        $this->assertSame($originalRoleId, $tenantBAdminAfter->role_id, 'Tenant B role_id must not change');
        $this->assertSame($originalActive, $tenantBAdminAfter->is_active, 'Tenant B is_active must not change');
        $this->assertSame('Tenant B Original', $tenantBAdminAfter->name, 'Tenant B name must not change');
    }

    /**
     * Within the same tenant, a matching email is still an update (no
     * regression of the legitimate same-tenant update path).
     */
    public function test_same_tenant_email_match_still_updates(): void
    {
        [$tenantA] = $this->twoTenants();
        $roleA = $this->createRole($tenantA);

        $existing = TenantAdmin::create([
            'tenant_id' => $tenantA->id,
            'role_id' => $roleA->id,
            'name' => 'Original Name',
            'username' => 'orig_user',
            'email' => 'exists@example.test',
            'phone' => '+3000000010',
            'password' => 'OriginalPass!1',
            'is_active' => 1,
        ]);

        $import = new TenantAdminsImportPreview(chunkSize: 100, tenantId: $tenantA->id, override: true);
        $import->collection(collect([[
            'role_id' => (string) $roleA->id,
            'name' => 'Updated Name',
            'email' => 'exists@example.test',
            'phone' => '+3000000010',
            'password' => '',
            'status' => '1',
        ]]));

        $stats = $import->getStats();
        $this->assertSame(1, $stats['updated'], 'Same-tenant match should still update');
        $this->assertSame(0, $stats['created']);
    }

    private function twoTenants(): array
    {
        return [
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
        ];
    }

    private function createRole(Tenant $tenant): TenantRole
    {
        $role = TenantRole::create([
            'tenant_id' => $tenant->id,
            'permission_type' => TenantRole::PERMISSION_TYPE_ALL,
            'permissions' => null,
        ]);
        $role->translateOrNew('en')->name = 'Role for '.$tenant->code;
        $role->save();

        return $role->fresh();
    }
}
