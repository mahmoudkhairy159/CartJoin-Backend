<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\App\Contracts\InvoiceNumberGeneratorInterface;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;
use Modules\Invoice\App\Models\InvoiceNumberSequence;
use Modules\Invoice\App\Models\InvoiceSetting;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * T027 — gapless numbering allocation (research.md's row-locked counter).
 *
 * IMPORTANT: this project's test database is SQLite in-memory (phpunit.xml),
 * a single-connection, single-writer engine. It cannot exercise true
 * multi-connection lock contention on `SELECT ... FOR UPDATE` the way MySQL
 * (this project's real database) can. What this test DOES verify, which is
 * still meaningful and regression-worthy on SQLite:
 *   - sequential next() calls for one tenant/series produce a gapless,
 *     strictly-increasing run of numbers (1, 2, 3, ...);
 *   - two different tenants never share or collide on a sequence, each
 *     starting its own counter at 1 independently of call interleaving;
 *   - a different series for the same tenant gets its own independent
 *     counter.
 * True concurrent-lock behavior (two overlapping transactions racing for
 * the same row) can only be fully verified against MySQL/MariaDB, e.g. in
 * a dedicated integration suite or manually per quickstart.md — it is not
 * achievable inside PHPUnit's single SQLite :memory: connection.
 */
class InvoiceNumberGeneratorConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    private InvoiceNumberGeneratorInterface $generator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->generator = app(InvoiceNumberGeneratorInterface::class);
    }

    public function test_sequential_calls_for_one_tenant_produce_consecutive_numbers(): void
    {
        $tenant = Tenant::factory()->create();

        $numbers = [];
        for ($i = 0; $i < 5; $i++) {
            $numbers[] = $this->generator->next((int) $tenant->id, 'standard');
        }

        $suffixes = array_map(
            static fn (string $number): int => (int) substr($number, -6),
            $numbers,
        );

        $this->assertSame([1, 2, 3, 4, 5], $suffixes);
        $this->assertSame(5, count(array_unique($numbers)));

        foreach ($numbers as $number) {
            $this->assertMatchesRegularExpression('/^INV-\d{6}-\d{6}$/', $number);
        }
    }

    public function test_two_different_tenants_never_collide_on_the_same_sequence(): void
    {
        $tenantA = Tenant::factory()->create();
        $tenantB = Tenant::factory()->create();

        // Interleave calls between the two tenants to simulate near-concurrent
        // issuance without relying on real thread/connection concurrency.
        $a1 = $this->generator->next((int) $tenantA->id, 'standard');
        $b1 = $this->generator->next((int) $tenantB->id, 'standard');
        $a2 = $this->generator->next((int) $tenantA->id, 'standard');
        $b2 = $this->generator->next((int) $tenantB->id, 'standard');

        // invoice_number is unique per (tenant_id, invoice_number), not
        // globally (data-model.md) — two tenants issuing their first
        // invoice in the same period legitimately produce the same
        // formatted string. What must never happen is one tenant's call
        // advancing the other's counter, asserted below via last_number.

        // Each tenant's counter starts at 1 and increments independently —
        // tenant B's calls never advance tenant A's counter or vice versa.
        $this->assertSame(1, (int) substr($a1, -6));
        $this->assertSame(1, (int) substr($b1, -6));
        $this->assertSame(2, (int) substr($a2, -6));
        $this->assertSame(2, (int) substr($b2, -6));

        $this->assertSame(2, InvoiceNumberSequence::where('tenant_id', $tenantA->id)->value('last_number'));
        $this->assertSame(2, InvoiceNumberSequence::where('tenant_id', $tenantB->id)->value('last_number'));
    }

    public function test_different_series_for_the_same_tenant_have_independent_counters(): void
    {
        $tenant = Tenant::factory()->create();

        $standard1 = $this->generator->next((int) $tenant->id, 'standard');
        $creditNote1 = $this->generator->next((int) $tenant->id, 'credit_note');
        $standard2 = $this->generator->next((int) $tenant->id, 'standard');

        $this->assertStringStartsWith('INV-', $standard1);
        $this->assertStringStartsWith('CN-', $creditNote1);
        $this->assertSame(1, (int) substr($standard1, -6));
        $this->assertSame(1, (int) substr($creditNote1, -6));
        $this->assertSame(2, (int) substr($standard2, -6));
    }

    public function test_numbering_reset_setting_drives_the_period_component(): void
    {
        $tenant = Tenant::factory()->create();

        InvoiceSetting::query()->create([
            'tenant_id' => $tenant->id,
            'numbering_reset' => InvoiceNumberingReset::NEVER,
        ]);

        $number = $this->generator->next((int) $tenant->id, 'standard');

        $this->assertSame('INV-'.InvoiceNumberingReset::NEVER_RESET_PERIOD.'-000001', $number);
    }
}
