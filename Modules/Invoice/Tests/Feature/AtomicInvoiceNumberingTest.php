<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use LogicException;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceNumberGeneratorInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceNumberingReset;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Events\CreditNoteIssued;
use Modules\Invoice\App\Events\InvoiceIssued;
use Modules\Invoice\App\Exceptions\InvoiceNotCreditableException;
use Modules\Invoice\App\Models\InvoiceNumberSequence;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\TenantAdmin\App\Models\TenantRole;
use RuntimeException;
use Tests\TestCase;

class AtomicInvoiceNumberingTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    private InvoiceServiceInterface $invoices;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->setUpInvoiceFixtures();
        $this->invoices = app(InvoiceServiceInterface::class);
    }

    public function test_number_allocation_requires_the_callers_document_transaction(): void
    {
        $generator = app(InvoiceNumberGeneratorInterface::class);
        DB::shouldReceive('transactionLevel')->once()->andReturn(0);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Invoice number allocation requires the document transaction.');
        $generator->next($this->tenantId, 'standard');
    }

    public function test_document_failure_rolls_back_number_lines_and_order_link_then_retry_is_gapless(): void
    {
        $order = $this->createPaidOrder('41.00');
        $this->createOrderItems($order, [['line_total' => '41.00']]);
        $reject = true;
        Event::listen(InvoiceIssued::class, static function () use (&$reject): void {
            if ($reject) {
                throw new RuntimeException('Invoice issuance test failure.');
            }
        });

        try {
            $this->invoices->issueForOrders([$order], (int) $order->user_id, 'failed-issue');
            $this->fail('Expected issuance failure.');
        } catch (RuntimeException $error) {
            $this->assertSame('Invoice issuance test failure.', $error->getMessage());
        }

        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_items', 0);
        $this->assertDatabaseMissing('invoice_number_sequences', ['tenant_id' => $this->tenantId]);
        $this->assertNull($order->fresh()->invoice_id);

        $reject = false;
        $invoice = $this->invoices->finalize($this->invoices->issueForOrders([$order], (int) $order->user_id, 'failed-issue'));
        $replay = $this->invoices->issueForOrders([$order], (int) $order->user_id, 'failed-issue');
        $this->assertSame($invoice->id, $replay->id);
        $this->assertSame(1, $invoice->sequence_series);
        $this->assertSame(1, $invoice->sequence_ordinal);
        $this->assertSame(1, $invoice->sequence_policy_version);
        $this->assertSame("INV-{$invoice->sequence_period}-000001", $invoice->invoice_number);
        $this->assertSame(1, InvoiceNumberSequence::where('tenant_id', $this->tenantId)->sole()->last_number);
    }

    public function test_stale_orders_cannot_be_relinked_or_numbered_under_another_key(): void
    {
        $order = $this->createPaidOrder('41.00');
        $other = $this->createPaidOrder('12.00', (int) $order->user_id);
        $this->createOrderItems($order, [['line_total' => '41.00']]);
        $this->createOrderItems($other, [['line_total' => '12.00']]);
        $invoice = $this->invoices->finalize($this->invoices->issueForOrders([$order], (int) $order->user_id, 'original-order-issue'));

        try {
            $this->invoices->issueForOrders([$other, $order], (int) $order->user_id, 'different-key');
            $this->fail('Expected already-assigned order to reject a new invoice.');
        } catch (InvalidArgumentException $error) {
            $this->assertSame('Invoice orders must exist in the same scope and be unassigned.', $error->getMessage());
        }

        $replay = $this->invoices->issueForOrders([$order], (int) $order->user_id, 'original-order-issue');
        $this->assertSame($invoice->invoice_number, $replay->invoice_number);
        $this->assertSame($invoice->id, $order->fresh()->invoice_id);
        $this->assertNull($other->fresh()->invoice_id);
        $this->assertDatabaseCount('invoices', 1);
        $this->assertSame(1, InvoiceNumberSequence::where('tenant_id', $this->tenantId)->sole()->last_number);
    }

    public function test_credit_note_failure_rolls_back_its_independent_counter_and_invoice_transition(): void
    {
        Queue::fake();
        $order = $this->createPaidOrder('60.00');
        [$item] = $this->createOrderItems($order, [['line_total' => '60.00']]);
        $invoice = $this->markInvoicePaid($this->invoices->issueForOrders([$order], (int) $order->user_id, 'credit-counter'));
        $refund = $this->createSettledRefund($order, [['order_item_id' => $item->id, 'amount' => '40.00']]);
        $creditNotes = app(CreditNoteServiceInterface::class);
        $reject = true;
        Event::listen(CreditNoteIssued::class, static function () use (&$reject): void {
            if ($reject) {
                throw new RuntimeException('Credit note issuance test failure.');
            }
        });

        try {
            $creditNotes->issueForRefund($refund);
            $this->fail('Expected issuance failure.');
        } catch (RuntimeException $error) {
            $this->assertSame('Credit note issuance test failure.', $error->getMessage());
        }

        $this->assertDatabaseCount('credit_notes', 0);
        $this->assertDatabaseCount('credit_note_items', 0);
        $this->assertDatabaseMissing('invoice_number_sequences', ['tenant_id' => $this->tenantId, 'series' => 'credit_note']);
        $this->assertSame(InvoiceStatus::PAID, $invoice->fresh()->status);

        $reject = false;
        $note = $creditNotes->issueForRefund($refund);
        $this->assertSame($note->id, $creditNotes->issueForRefund($refund)->id);
        $this->assertSame(2, $note->sequence_series);
        $this->assertSame(1, $note->sequence_ordinal);
        $this->assertSame(1, $note->sequence_policy_version);
        $this->assertSame("CN-{$note->sequence_period}-000001", $note->credit_note_number);
        $this->assertDatabaseCount('invoice_number_sequences', 2);
    }

    public function test_credit_note_checks_persisted_settlement_without_breaking_issued_document_replay(): void
    {
        Queue::fake();
        $order = $this->createPaidOrder('50.00');
        [$item] = $this->createOrderItems($order, [['line_total' => '50.00']]);
        $invoice = $this->markInvoicePaid($this->invoices->issueForOrders([$order], (int) $order->user_id, 'persisted-refund'));
        $refund = $this->createSettledRefund($order, [['order_item_id' => $item->id, 'amount' => '20.00']]);
        $stored = Refund::where('tenant_id', $this->tenantId)->whereKey($refund->id);
        $stored->update(['status' => RefundStatus::PENDING->value]);
        $creditNotes = app(CreditNoteServiceInterface::class);

        try {
            $creditNotes->issueForRefund($refund);
            $this->fail('Expected the stored unsettled refund to reject issuance.');
        } catch (InvoiceNotCreditableException $error) {
            $this->assertSame('A credit note requires a settled refund.', $error->getMessage());
        }

        $this->assertDatabaseCount('credit_notes', 0);
        $this->assertDatabaseMissing('invoice_number_sequences', ['tenant_id' => $this->tenantId, 'series' => 'credit_note']);
        $this->assertSame(InvoiceStatus::PAID, $invoice->fresh()->status);

        $stored->update(['status' => RefundStatus::SUCCEEDED->value]);
        $note = $creditNotes->issueForRefund($refund);
        $stored->update(['status' => RefundStatus::PENDING->value]);
        $this->assertSame($note->id, $creditNotes->issueForRefund($refund)->id);
        $this->assertSame(1, $note->sequence_ordinal);
        $this->assertDatabaseCount('credit_notes', 1);
    }

    public function test_reset_changes_are_effective_at_the_next_utc_boundary_and_keep_prior_numbers(): void
    {
        $this->travelTo(CarbonImmutable::parse('2031-05-01T02:59:59+03:00'));
        $beforeOrder = $this->createPaidOrder('10.00');
        $settings = $this->invoices->updateSettings($this->tenantId, [
            'is_enabled' => false,
            'numbering_reset' => InvoiceNumberingReset::YEARLY->value,
        ], 42);
        $this->invoices->updateSettings($this->tenantId, ['numbering_reset' => InvoiceNumberingReset::YEARLY->value], 42);
        $this->assertFalse($settings->is_enabled);
        $this->assertSame([
            'numbering_reset' => 2,
            'active_numbering_reset' => 3,
            'active_numbering_policy_version' => 1,
            'numbering_reset_effective_on' => '2031-05-01',
        ], $this->invoices->numberingSettings($settings));
        $this->assertDatabaseCount('invoice_numbering_policies', 1);
        $this->assertDatabaseHas('invoice_numbering_policies', [
            'tenant_id' => $this->tenantId, 'version' => 2, 'numbering_reset' => 2, 'previous_numbering_reset' => 3,
            'effective_on' => '2031-05-01', 'requested_at' => '2031-04-30 23:59:59', 'requested_by' => 42,
        ]);

        $before = $this->invoices->finalize($this->invoices->issueForOrders([$beforeOrder], (int) $beforeOrder->user_id, 'before-reset'));
        $this->assertSame('INV-203104-000001', $before->invoice_number);
        $this->assertSame(1, $before->sequence_policy_version);

        $this->travelTo(CarbonImmutable::parse('2031-05-01 00:00:00 UTC'));
        $afterOrder = $this->createPaidOrder('10.00');
        $after = $this->invoices->finalize($this->invoices->issueForOrders([$afterOrder], (int) $afterOrder->user_id, 'after-reset'));
        $this->assertSame('INV-203100-000001', $after->invoice_number);
        $this->assertSame(2, $after->sequence_policy_version);
        $this->assertSame('INV-203104-000001', $before->fresh()->invoice_number);

        $next = $this->invoices->updateSettings($this->tenantId, ['numbering_reset' => InvoiceNumberingReset::NEVER->value]);
        $this->assertSame('2032-01-01', $this->invoices->numberingSettings($next)['numbering_reset_effective_on']);
    }

    public function test_settings_api_preserves_legacy_fields_and_keeps_a_scoped_actor_receipt(): void
    {
        $this->travelTo(CarbonImmutable::parse('2031-05-20 12:00:00 UTC'));
        config(['tenancy.enabled' => true]);
        $role = TenantRole::create([
            'tenant_id' => $this->tenantId, 'permission_type' => TenantRole::PERMISSION_TYPE_CUSTOM,
            'permissions' => ['invoice-settings.manage'],
        ]);
        $actor = TenantAdmin::factory()->forTenant($this->tenantId)->create(['role_id' => $role->id]);
        $url = '/api/tenant/v1/invoice-settings';

        $this->actingAs($actor, 'tenant-api')->putJson($url, ['is_enabled' => false, 'numbering_reset' => 1])
            ->assertOk()->assertJsonPath('data.is_enabled', false)->assertJsonPath('data.numbering_reset', 1)
            ->assertJsonPath('data.active_numbering_reset', 3)->assertJsonPath('data.numbering_reset_effective_on', '2031-06-01');
        $this->assertDatabaseHas('invoice_numbering_policies', [
            'tenant_id' => $this->tenantId, 'version' => 2, 'requested_by' => $actor->id,
        ]);
        $this->getJson($url)->assertOk()->assertJsonPath('data.numbering_reset', 1)
            ->assertJsonPath('data.active_numbering_policy_version', 1);
    }
}
