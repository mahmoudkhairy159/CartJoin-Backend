<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Invoice\App\Contracts\InvoiceNumberGeneratorInterface;
use Modules\Invoice\App\Contracts\InvoiceSequenceAuditInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Models\InvoiceNumberSequence;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Tenant\App\Models\Tenant;
use Tests\TestCase;

/**
 * T078 — the admin sequence integrity report flags a corrupted sequence
 * (last_number drifted from the actual issued count) and leaves a healthy
 * sequence unflagged (REQ-078-014).
 */
class InvoiceSequenceIntegrityTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    private InvoiceServiceInterface $invoices;

    private InvoiceNumberGeneratorInterface $generator;

    private InvoiceSequenceAuditInterface $audit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvoiceFixtures();
        $this->invoices = app(InvoiceServiceInterface::class);
        $this->generator = app(InvoiceNumberGeneratorInterface::class);
        $this->audit = app(InvoiceSequenceAuditInterface::class);
    }

    public function test_a_healthy_sequence_is_not_flagged(): void
    {
        $order = $this->createPaidOrder('20.00');
        $this->createOrderItems($order, [['line_total' => '20.00']]);
        $this->invoices->finalize($this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-seq-001'));
        $this->audit->refresh($this->tenantId);

        $report = collect($this->generator->integrityReport($this->tenantId))
            ->firstWhere('series', 'standard');

        $this->assertNotNull($report);
        $this->assertFalse($report['gap']);
        $this->assertSame(1, $report['last_number']);
        $this->assertSame(1, $report['expected_count']);
    }

    public function test_a_drifted_last_number_is_flagged_as_a_gap(): void
    {
        $order = $this->createPaidOrder('20.00');
        $this->createOrderItems($order, [['line_total' => '20.00']]);
        $this->invoices->finalize($this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-seq-002'));

        // Corrupt the counter directly, simulating a drift the report must
        // catch without trusting last_number as its own source of truth.
        InvoiceNumberSequence::where('tenant_id', $this->tenantId)
            ->where('series', 'standard')
            ->update(['last_number' => 5]);
        $this->audit->refresh($this->tenantId);

        $report = collect($this->generator->integrityReport($this->tenantId))
            ->firstWhere('series', 'standard');

        $this->assertNotNull($report);
        $this->assertTrue($report['gap']);
        $this->assertSame(5, $report['last_number']);
        $this->assertSame(1, $report['expected_count']);
    }

    public function test_report_can_be_scoped_to_a_single_tenant(): void
    {
        $order = $this->createPaidOrder('20.00');
        $this->createOrderItems($order, [['line_total' => '20.00']]);
        $this->invoices->finalize($this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-seq-003'));

        $otherTenant = Tenant::factory()->create();
        $otherTenant->run(function () use ($otherTenant) {
            $this->generator->next((int) $otherTenant->id, 'standard');
            $this->audit->refresh((int) $otherTenant->id);
        });
        $this->audit->refresh($this->tenantId);

        $report = $this->generator->integrityReport($this->tenantId);
        $this->assertNotEmpty($report);

        foreach ($report as $row) {
            $this->assertSame($this->tenantId, $row['tenant_id']);
        }
    }
}
