<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Admin\App\Models\Admin;
use Modules\Invoice\App\Contracts\InvoiceSequenceAuditInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Jobs\RefreshInvoiceSequenceAuditJob;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Tenant\App\Models\Tenant;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use Tests\TestCase;

final class InvoiceSequenceAuditTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    private InvoiceSequenceAuditInterface $audit;

    protected function setUp(): void
    {
        parent::setUp();
        config(['tenancy.enabled' => true]);
        $this->setUpInvoiceFixtures();
        $this->audit = app(InvoiceSequenceAuditInterface::class);
    }

    public function test_equal_counts_do_not_hide_a_missing_ordinal_or_a_stray_document(): void
    {
        $this->counter('standard', '202609', 2);
        $this->invoice('INV-202609-000001', ['status' => InvoiceStatus::CANCELLED->value]);
        $stray = $this->invoice('INV-202609-000003', [
            'sequence_series' => 1, 'sequence_period' => '202609', 'sequence_ordinal' => 3, 'sequence_policy_version' => 1,
        ]);
        $this->invoice('PF-202600-000001', ['series' => 'proforma']);
        $this->counter('credit_note', '202610', 2);
        $invalid = $this->invoice('INV-202699-000005');
        $this->audit->refresh($this->tenantId);

        $cohorts = collect($this->audit->integrity($this->tenantId))->keyBy('series');
        self::assertSame(2, $cohorts['standard']['last_number']);
        self::assertSame(2, $cohorts['standard']['expected_count']);
        self::assertTrue($cohorts['standard']['gap']);
        self::assertFalse($cohorts['proforma']['counter_exists']);
        self::assertSame(0, $cohorts['credit_note']['issued_count']);
        $findings = collect($this->audit->exceptions($this->tenantId, ['series' => 'standard'])['findings']['data']);
        self::assertSame(2, $findings->firstWhere('kind', 'missing_range')['ordinal_from']);
        self::assertSame(2, $findings->firstWhere('kind', 'missing_range')['ordinal_to']);
        self::assertSame($stray, $findings->firstWhere('kind', 'out_of_range')['document_id']);
        $all = collect($this->audit->exceptions($this->tenantId, [])['findings']['data']);
        self::assertSame('202600', $all->firstWhere('kind', 'missing_counter')['period']);
        self::assertSame('PF-202600-000001', $all->firstWhere('kind', 'missing_counter')['document_number']);
        self::assertSame('credit_note', $all->firstWhere('kind', 'orphan_counter')['series']);
        $unclassifiable = $all->firstWhere('kind', 'unclassifiable_document');
        self::assertSame($invalid, $unclassifiable['document_id']);
        self::assertNull($unclassifiable['ordinal_from']);

        $this->assertDatabaseCount('invoice_sequence_audit_ordinals', 0);
        $this->audit->refresh($this->tenantId);
        self::assertCount(6, $this->audit->exceptions($this->tenantId, [])['findings']['data']);
    }

    public function test_duplicate_ordinals_across_cursor_pages_keep_both_source_references(): void
    {
        $this->counter('standard', '202609', 100);
        foreach (range(1, 100) as $ordinal) {
            $this->invoice(sprintf('INV-202609-%06d', $ordinal));
        }
        $duplicate = $this->invoice('INV-202609-0000100');
        $this->audit->refresh($this->tenantId);

        $first = $this->audit->exceptions($this->tenantId, ['kind' => 'duplicate_ordinal', 'per_page' => 1]);
        $second = $this->audit->exceptions($this->tenantId, ['kind' => 'duplicate_ordinal', 'per_page' => 1, 'page' => 2]);
        self::assertSame(2, $first['findings']['pagination']['total']);
        self::assertSame('INV-202609-000100', $first['findings']['data'][0]['document_number']);
        self::assertSame($duplicate, $second['findings']['data'][0]['document_id']);
        self::assertSame(100, $second['findings']['data'][0]['ordinal_to']);
        self::assertSame(101, $this->audit->integrity($this->tenantId)[0]['issued_count']);
    }

    public function test_refresh_preserves_issued_invoice_and_credit_note_bytes_and_numbers(): void
    {
        $files = Storage::fake('local');
        $files->put('legacy-invoice.pdf', '%PDF-original invoice');
        $files->put('legacy-credit.pdf', '%PDF-original credit');
        $invoice = $this->invoice('INV-000000-000001', ['pdf_path' => 'legacy-invoice.pdf']);
        $order = $this->createPaidOrder('12.00');
        $refund = $this->createSettledRefund($order, []);
        $note = DB::table('credit_notes')->insertGetId([
            'tenant_id' => $this->tenantId, 'invoice_id' => $invoice, 'refund_id' => $refund->id,
            'credit_note_number' => 'CN-000000-000007', 'subtotal' => '0.00', 'grand_total' => '0.00',
            'issued_at' => now(), 'pdf_path' => 'legacy-credit.pdf',
        ]);
        $this->counter('standard', '000000', 1);
        $this->counter('credit_note', '000000', 1);
        $this->audit->refresh($this->tenantId);

        self::assertSame('%PDF-original invoice', $files->get('legacy-invoice.pdf'));
        self::assertSame('%PDF-original credit', $files->get('legacy-credit.pdf'));
        $this->assertDatabaseHas('invoices', ['id' => $invoice, 'invoice_number' => 'INV-000000-000001', 'sequence_ordinal' => null]);
        $this->assertDatabaseHas('credit_notes', ['id' => $note, 'credit_note_number' => 'CN-000000-000007', 'sequence_ordinal' => null]);
        $this->actingAs(Admin::factory()->superAdmin()->create(), 'admin-api')
            ->getJson('/api/admin/v1/invoice-sequences/documents/credit_note/'.$note)
            ->assertOk()->assertJsonPath('data.document_number', 'CN-000000-000007')->assertJsonPath('data.invoice_id', $invoice)
            ->assertJsonMissingPath('data.pdf_path');
        $this->getJson('/api/admin/v1/invoice-sequences/integrity?tenant_id='.$this->tenantId)
            ->assertOk()->assertJsonPath('data.0.tenant_id', $this->tenantId)->assertJsonPath('data.0.series', 'credit_note')
            ->assertJsonPath('data.0.period', '000000')->assertJsonPath('data.0.last_number', 1)
            ->assertJsonPath('data.0.expected_count', 1)->assertJsonPath('data.0.gap', true)
            ->assertJsonPath('data.0.policy_version', 1)->assertJsonStructure(['data' => [['audited_at'], ['audited_at']]]);
    }

    public function test_audit_routes_enforce_read_grants_and_tenant_scope(): void
    {
        $this->getJson('/api/tenant/v1/invoice-sequences/integrity')->assertUnauthorized();
        $this->actingAs($this->staff($this->tenant, ['invoices.show']), 'tenant-api');
        $this->getJson('/api/tenant/v1/invoice-sequences/integrity')->assertForbidden();
        $this->actingAs($this->staff($this->tenant, ['invoice-sequences.show']), 'tenant-api');
        $this->getJson('/api/tenant/v1/invoice-sequences/exceptions')->assertOk()->assertJsonPath('data.audit_pending', true);

        $invalid = $this->invoice('unclassified-audit-fixture');
        $this->audit->refresh($this->tenantId);
        $foreign = Tenant::factory()->create();
        $other = $this->invoice('foreign-unclassified-fixture', ['tenant_id' => $foreign->id]);
        $foreign->run(fn () => $this->audit->refresh($foreign->id));
        $this->getJson('/api/tenant/v1/invoice-sequences/exceptions?kind=unclassifiable_document')
            ->assertOk()->assertJsonPath('data.audit_pending', false)->assertJsonPath('data.findings.pagination.total', 1)
            ->assertJsonPath('data.findings.data.0.document_id', $invalid);
        $this->getJson('/api/tenant/v1/invoice-sequences/exceptions?tenant_id='.$foreign->id)->assertUnprocessable();
        $this->getJson('/api/tenant/v1/invoice-sequences/documents/invoice/'.$other)->assertNotFound();
        $this->getJson('/api/tenant/v1/invoice-sequences/documents/invoice/'.$invalid)->assertOk();
        $this->actingAs(Admin::factory()->withPermissions(['invoices.show'])->create(), 'admin-api')
            ->getJson('/api/admin/v1/invoice-sequences/integrity')->assertForbidden();
        $this->actingAs(Admin::factory()->withPermissions(['invoices.export'])->create(), 'admin-api');
        $this->getJson('/api/admin/v1/invoice-sequences/exceptions?tenant_id='.$foreign->id)
            ->assertOk()->assertJsonPath('data.findings.pagination.total', 1)->assertJsonPath('data.findings.data.0.document_id', $other);
    }

    public function test_command_queues_a_tenant_audit_without_running_the_scan(): void
    {
        Bus::fake(RefreshInvoiceSequenceAuditJob::class);
        $this->artisan('invoice:queue-sequence-audit', ['tenant' => $this->tenantId])->assertSuccessful();
        Bus::assertDispatched(RefreshInvoiceSequenceAuditJob::class, fn ($job) => $job->tenantId === $this->tenantId && $job->queue === 'maintenance');
        $this->assertDatabaseCount('invoice_sequence_audits', 0);
    }

    private function counter(string $series, string $period, int $last): void
    {
        DB::table('invoice_number_sequences')->insert(['tenant_id' => $this->tenantId, 'series' => $series, 'period' => $period, 'last_number' => $last]);
    }

    private function invoice(string $number, array $overrides = []): int
    {
        return DB::table('invoices')->insertGetId($overrides + [
            'tenant_id' => $this->tenantId, 'invoice_number' => $number, 'series' => 'standard',
            'currency_id' => $this->invoiceFixtureCurrencyId(), 'subtotal' => '12.00', 'grand_total' => '12.00', 'status' => InvoiceStatus::ISSUED->value,
        ]);
    }

    private function staff(Tenant $tenant, array $permissions): TenantAdmin
    {
        $role = TenantRole::create(['tenant_id' => $tenant->id, 'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM, 'permissions' => $permissions]);

        return TenantAdmin::factory()->forTenant($tenant->id)->create(['role_id' => $role->id]);
    }
}
