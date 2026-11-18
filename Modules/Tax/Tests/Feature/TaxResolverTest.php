<?php

declare(strict_types=1);

namespace Modules\Tax\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Tax\App\Contracts\TaxResolverInterface;
use Tests\TestCase;

/**
 * REQ-054-002 — TaxResolverInterface::resolveRate(int $tenantId): ?string.
 *
 * Verifies the producer-owned rate-resolution contract consumed by
 * Modules\Pricing's TaxStage: the container binds the interface, and its
 * selection logic ("most recent active row", the same tie-break TaxStage
 * historically inlined) returns byte-identical results for the general-rate
 * path — including the `null` zero-rated fallback for tenants with no
 * active tax row.
 *
 * Seeded directly via DB::table() (FKs disabled in the test env) since the
 * contract under test is the resolver's query + return, not FK integrity.
 */
class TaxResolverTest extends TestCase
{
    use RefreshDatabase;

    private function insertTax(int $tenantId, string $rate, int $isActive = 1, ?int $id = null): int
    {
        return DB::table('taxes')->insertGetId(array_filter([
            'id' => $id,
            'tenant_id' => $tenantId,
            'code' => 'TX'.$tenantId.'_'.$rate.($id ? '_'.$id : ''),
            'rate' => $rate,
            'country_id' => null,
            'is_active' => $isActive,
            'created_at' => now(),
            'updated_at' => now(),
        ], fn ($value) => $value !== null));
    }

    public function test_interface_is_bound_to_the_resolver(): void
    {
        $this->assertInstanceOf(
            TaxResolverInterface::class,
            app(TaxResolverInterface::class),
            'TaxResolverInterface must be resolvable from the container'
        );
    }

    public function test_resolves_the_active_rate_for_a_tenant(): void
    {
        $this->insertTax(tenantId: 100, rate: '15.0000');

        $rate = app(TaxResolverInterface::class)->resolveRate(100);

        $this->assertSame('15.0000', $rate, 'must return the active tax rate as a decimal string');
    }

    public function test_returns_null_when_no_active_tax_row_exists(): void
    {
        $rate = app(TaxResolverInterface::class)->resolveRate(999);

        $this->assertNull($rate, 'a tenant with no tax rows must resolve null (zero-rated)');
    }

    public function test_ignores_inactive_rows(): void
    {
        $this->insertTax(tenantId: 100, rate: '5.0000', isActive: 0);
        $this->insertTax(tenantId: 100, rate: '15.0000', isActive: 1);

        $rate = app(TaxResolverInterface::class)->resolveRate(100);

        $this->assertSame('15.0000', $rate, 'inactive rows must be skipped');
    }

    public function test_tie_break_is_most_recent_by_id(): void
    {
        // Explicitly ordered ids so the "most recent" expectation is
        // deterministic regardless of insert order.
        $this->insertTax(tenantId: 100, rate: '10.0000', id: 10);
        $this->insertTax(tenantId: 100, rate: '20.0000', id: 20);

        $rate = app(TaxResolverInterface::class)->resolveRate(100);

        $this->assertSame('20.0000', $rate, 'with multiple active rows, the highest-id (most recent) row wins — preserving TaxStage behaviour');
    }

    public function test_is_tenant_scoped(): void
    {
        $this->insertTax(tenantId: 100, rate: '15.0000');
        $this->insertTax(tenantId: 200, rate: '20.0000');

        $this->assertSame('15.0000', app(TaxResolverInterface::class)->resolveRate(100));
        $this->assertSame('20.0000', app(TaxResolverInterface::class)->resolveRate(200));
    }
}
