<?php

declare(strict_types=1);

namespace Modules\TenantAdmin\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantRole;
use Modules\TenantAdmin\Database\Seeders\TenantAdminRoleSeeder;
use Tests\TestCase;

/** The development schema now declares tenant roles directly. The historical
 * July backfill was folded into the create migration; do not recreate a removed
 * migration or bypass current model context guards to test an obsolete shape. */
final class TenantRoleBackfillTest extends TestCase
{
    use RefreshDatabase;

    public function test_current_schema_seeds_private_role_copies_idempotently(): void
    {
        $first = Tenant::factory()->create();
        $second = Tenant::factory()->create();
        $this->seed(TenantAdminRoleSeeder::class);
        $this->seed(TenantAdminRoleSeeder::class);
        $roles = TenantRole::query()->with('translations')->get();
        self::assertCount(2, $roles);
        self::assertCount(2, $roles->pluck('tenant_id')->unique());
        foreach ([$first, $second] as $tenant) {
            $role = $roles->firstWhere('tenant_id', $tenant->id);
            self::assertNotNull($role);
            self::assertSame(1, $role->permission_type->value);
            self::assertCount(2, $role->translations);
        }
    }

    public function test_tenant_roles_require_a_tenant_at_the_database_boundary(): void
    {
        $this->expectException(QueryException::class);
        DB::table('tenant_roles')->insert(['permission_type' => 1, 'permissions' => null]);
    }
}
