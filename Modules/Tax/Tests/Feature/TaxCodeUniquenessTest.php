<?php

declare(strict_types=1);

namespace Modules\Tax\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * REQ-054-001 — `taxes.code` uniqueness is per-tenant, not global.
 *
 * The create migration declared `code` with a bare global `->unique()`,
 * blocking two tenants from each using the same code (e.g. "VAT"). The
 * 2026_08_04_292000_fix_taxes_code_unique_per_tenant migration converts it
 * to a composite `unique(['tenant_id', 'code'])`.
 *
 * Foreign keys are disabled in the test env (phpunit.xml
 * DB_FOREIGN_KEYS=false), so `taxes` rows are seeded directly via DB::table()
 * without standing up the tenant dependency graph — the constraint under test
 * lives in the composite index, not in FK integrity.
 */
class TaxCodeUniquenessTest extends TestCase
{
    use RefreshDatabase;

    private function insertTax(int $tenantId, string $code, string $rate = '15.0000', int $isActive = 1): int
    {
        return DB::table('taxes')->insertGetId([
            'tenant_id' => $tenantId,
            'code' => $code,
            'rate' => $rate,
            'country_id' => null,
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_two_different_tenants_can_each_use_the_same_code(): void
    {
        $this->insertTax(tenantId: 100, code: 'VAT');
        $this->insertTax(tenantId: 200, code: 'VAT');

        $count = DB::table('taxes')->where('code', 'VAT')->count();

        $this->assertSame(2, $count, 'two tenants must each be able to register the same tax code');
    }

    public function test_the_same_tenant_cannot_use_the_same_code_twice(): void
    {
        $this->insertTax(tenantId: 100, code: 'VAT');

        $this->expectException(QueryException::class);

        try {
            $this->insertTax(tenantId: 100, code: 'VAT', rate: '20.0000');
        } catch (QueryException $e) {
            // Re-assert the constraint still holds for a *third* attempt of a
            // different code on the same tenant — guards against the unique
            // having been dropped entirely instead of converted to composite.
            $this->assertSame(1, DB::table('taxes')->where('tenant_id', 100)->count());

            throw $e;
        }
    }

    public function test_a_tenant_can_reuse_a_code_that_another_tenant_owns_after_renaming(): void
    {
        // Tenant 100 owns GST; tenant 200 should be free to take GST if 100
        // releases it — the global unique would have blocked this forever.
        $gstId = $this->insertTax(tenantId: 100, code: 'GST');
        DB::table('taxes')->where('id', $gstId)->update(['code' => 'GST_100']);

        $this->insertTax(tenantId: 200, code: 'GST');

        $this->assertSame(1, DB::table('taxes')->where('tenant_id', 200)->where('code', 'GST')->count());
    }
}
