<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use App\Contracts\Tenancy\TenantContextInterface;
use App\Enums\Tenancy\Origin;
use App\Enums\Tenancy\Surface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Jobs\RenderCreditNotePdfJob;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Refund\App\Enums\RefundDestination;
use Modules\Refund\App\Enums\RefundFundingRail;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Modules\Refund\App\Models\RefundCommand;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
use ReflectionClass;
use Tests\TestCase;

/**
 * T065 — exactly one credit note per settled refund, idempotent on retry,
 * with the tax split copied verbatim from refund_items (REQ-078-009), and
 * the parent invoice transitioning to partially_credited/credited
 * (REQ-078-008).
 */
class IssueCreditNoteOnRefundSettledTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    private InvoiceServiceInterface $invoices;

    private CreditNoteServiceInterface $creditNotes;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpInvoiceFixtures();
        $this->invoices = app(InvoiceServiceInterface::class);
        $this->creditNotes = app(CreditNoteServiceInterface::class);
    }

    public function test_settling_a_partial_refund_issues_one_credit_note_with_a_verbatim_tax_split(): void
    {
        $order = $this->createPaidOrder('100.00');
        [$item] = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'tax_amount' => '10.00'],
        ]);
        $this->markInvoicePaid($this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-cn-001'));

        $refund = $this->createSettledRefund($order, [
            ['order_item_id' => (int) $item->id, 'amount' => '40.00', 'tax_amount' => '4.00'],
        ]);

        $creditNote = $this->creditNotes->issueForRefund($refund);

        $this->assertSame($this->tenantId, $creditNote->tenant_id);
        $this->assertSame('40.00', (string) $creditNote->subtotal);
        $this->assertSame('4.00', (string) $creditNote->tax_total);
        $this->assertSame('44.00', (string) $creditNote->grand_total);
        $this->assertNotEmpty($creditNote->credit_note_number);
        $this->assertStringStartsWith('CN-', $creditNote->credit_note_number);
    }

    public function test_customer_credit_notes_include_their_real_reference_amount_and_currency_only_in_the_current_store(): void
    {
        $currency = Currency::factory()->create(['code' => 'USD']);
        $order = $this->createPaidOrder('100.00');
        $order->update(['currency_id' => $currency->id]);
        [$item] = $this->createOrderItems($order, [['line_total' => '100.00', 'tax_amount' => '0.00']]);
        $invoice = $this->markInvoicePaid($this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'credit-note-customer-display'));
        $refund = $this->createSettledRefund($order, [['order_item_id' => $item->id, 'amount' => '25.00', 'tax_amount' => '0.00']]);
        $note = $this->creditNotes->issueForRefund($refund);
        $note->forceFill(['pdf_path' => 'private-storage-marker/document.pdf'])->saveQuietly();
        $buyer = User::findOrFail($order->user_id);
        config(['tenancy.enabled' => true]);
        $token = Auth::guard('user-api')->login($buyer);
        $this->withHeader('X-Tenant-ID', (string) $this->tenantId)->withToken($token);
        $this->getJson('/api/user/v1/credit-notes')->assertOk()
            ->assertJsonPath('data.data.0.credit_note_number', $note->credit_note_number)
            ->assertJsonPath('data.data.0.invoice_number', $invoice->invoice_number)
            ->assertJsonPath('data.data.0.grand_total', '25.00')
            ->assertJsonPath('data.data.0.currency', 'USD');
        $this->getJson('/api/user/v1/credit-notes?invoiceId='.$invoice->id.'&per_page=1')
            ->assertOk()->assertJsonPath('data.data.0.id', $note->id);
        $this->getJson('/api/user/v1/credit-notes?invoiceId='.($invoice->id + 1))
            ->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson('/api/user/v1/credit-notes?invoice_id='.$invoice->id)
            ->assertOk()->assertJsonPath('data.data.0.id', $note->id);
        foreach ([$note->credit_note_number, $invoice->invoice_number] as $reference) {
            $this->getJson('/api/user/v1/credit-notes?'.http_build_query(['search' => $reference]))
                ->assertOk()->assertJsonPath('data.data.0.id', $note->id)
                ->assertJsonMissingPath('data.data.0.pdf_path');
        }
        $this->getJson('/api/user/v1/credit-notes?search=private-storage-marker')
            ->assertOk()->assertJsonCount(0, 'data.data');
        $this->getJson('/api/user/v1/credit-notes?invoiceId[]=1&search[]=x&issuedAtTo=invalid&page=0')
            ->assertUnprocessable()->assertJsonPath('statusCode', 422)
            ->assertJsonValidationErrors(['invoiceId', 'search', 'issuedAtTo', 'page']);
        $other = Tenant::factory()->create();
        $this->withHeader('X-Tenant-ID', (string) $other->id)->getJson('/api/user/v1/credit-notes')->assertOk()->assertJsonCount(0, 'data.data');
    }

    public function test_credit_note_pdf_jobs_scope_new_and_preexisting_queue_payloads(): void
    {
        $queue = Queue::getFacadeRoot();
        Queue::fake([RenderCreditNotePdfJob::class]);
        $disk = Storage::fake(config('invoice.pdf_disk', 'local'));
        $order = $this->createPaidOrder('100.00');
        [$item] = $this->createOrderItems($order, [['line_total' => '100.00']]);
        $this->markInvoicePaid($this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'credit-note-pdf-tenancy'));
        $refund = $this->createSettledRefund($order, [['order_item_id' => $item->id, 'amount' => '25.00']]);
        $note = $this->creditNotes->issueForRefund($refund);
        $queued = Queue::pushed(RenderCreditNotePdfJob::class)->sole();
        $this->assertSame($this->tenantId, $queued->tenantId);
        $this->assertTrue($queued->afterCommit);
        Queue::swap($queue);

        $other = Tenant::factory()->create();
        $path = "credit-notes/{$note->tenant_id}/{$note->credit_note_number}.pdf";
        RenderCreditNotePdfJob::dispatchSync((int) $other->id, (int) $note->id, 'wrong-tenant');
        $disk->assertMissing($path);
        $this->assertNull($note->fresh()->pdf_path);

        $legacy = (new ReflectionClass(RenderCreditNotePdfJob::class))->newInstanceWithoutConstructor();
        $legacy->__unserialize(['creditNoteId' => (int) $note->id, 'trackingId' => 'legacy', 'queue' => 'default']);
        $context = app(TenantContextInterface::class);
        $context->run($other, Surface::BACKGROUND_WORK, Origin::UNIT_OF_WORK, function () use ($legacy, $context, $other): void {
            dispatch_sync($legacy);
            $this->assertSame((int) $other->id, $context->id());
        });

        $disk->assertExists($path);
        $this->assertSame($path, $note->fresh()->pdf_path);
    }

    public function test_buyers_can_trace_a_cancellation_refund_before_and_after_a_credit_note_is_issued(): void
    {
        $buyer = User::factory()->create();
        $stranger = User::factory()->create();
        $otherStore = Tenant::factory()->create();
        $currency = Currency::factory()->create(['code' => 'USD']);
        $order = $this->createPaidOrder('60.00', $buyer->id);
        $order->update(['currency_id' => $currency->id]);
        [$item] = $this->createOrderItems($order, [['line_total' => '60.00']]);
        $invoice = $this->markInvoicePaid($this->invoices->issueForOrders([$order->fresh()], $buyer->id, 'buyer-cancellation-trace'));
        $command = RefundCommand::create([
            'tenant_id' => $this->tenantId, 'order_id' => $order->id, 'idempotency_key' => 'cancellation-trace',
            'source_type' => 'order_cancellation', 'source_id' => $order->id,
        ]);
        $refund = $this->createSettledRefund($order, [['order_item_id' => $item->id, 'amount' => '60.00']]);
        $refund->update([
            'currency_id' => $currency->id, 'status' => RefundStatus::PENDING, 'settled_at' => null,
            'refund_command_id' => $command->id, 'destination' => RefundDestination::ORIGINAL_PAYMENT,
            'funding_rail' => RefundFundingRail::EXTERNAL, 'provider_refund_id' => 'private-provider-reference',
        ]);
        $older = Refund::factory()->create([
            'tenant_id' => $this->tenantId, 'order_id' => $order->id, 'refund_command_id' => $command->id,
            'currency_id' => $currency->id, 'status' => RefundStatus::FAILED, 'amount' => '60.00',
        ]);
        $refund->update(['retry_of_refund_id' => $older->id]);

        config(['tenancy.enabled' => true]);
        $this->withHeader('X-Tenant-ID', (string) $this->tenantId)->getJson('/api/user/v1/credit-notes/1')->assertUnauthorized();
        $this->withToken(Auth::guard('user-api')->login($buyer));
        $this->getJson('/api/user/v1/refunds/'.$refund->id)->assertOk()
            ->assertJsonPath('data.invoice_id', $invoice->id)->assertJsonPath('data.invoice_number', $invoice->invoice_number)
            ->assertJsonPath('data.order_number', $order->order_number)->assertJsonPath('data.source_type', 'order_cancellation')
            ->assertJsonPath('data.retry_of_refund_id', $older->id)->assertJsonPath('data.credit_note_id', null)
            ->assertJsonPath('data.funding_rail', RefundFundingRail::EXTERNAL->value)
            ->assertJsonPath('data.destination', RefundDestination::ORIGINAL_PAYMENT->value)
            ->assertJsonPath('data.currency', 'USD')->assertJsonPath('data.status', RefundStatus::PENDING->value)
            ->assertDontSee('private-provider-reference');
        $this->getJson('/api/user/v1/refunds?per_page=1&page=1')->assertOk()->assertJsonCount(1, 'data.data');
        $this->getJson('/api/user/v1/refunds?per_page=1&page=2')->assertOk()->assertJsonCount(1, 'data.data');
        $this->getJson('/api/user/v1/refunds/'.$older->id)->assertOk()->assertJsonPath('data.replacement_refund_id', $refund->id);

        $refund->update(['status' => RefundStatus::SUCCEEDED, 'settled_at' => now()]);
        $note = $this->creditNotes->issueForRefund($refund->fresh());
        $noteUrl = '/api/user/v1/credit-notes/'.$note->id;
        $this->getJson('/api/user/v1/refunds/'.$refund->id)->assertOk()->assertJsonPath('data.credit_note_id', $note->id);
        $this->getJson($noteUrl)->assertOk()->assertJsonPath('data.invoice_number', $invoice->invoice_number)
            ->assertJsonPath('data.credit_note_number', $note->credit_note_number)->assertJsonMissingPath('data.pdf_path');
        $this->withHeader('X-Tenant-ID', (string) $otherStore->id)->getJson($noteUrl)->assertNotFound();
        $this->withHeader('X-Tenant-ID', (string) $otherStore->id)->getJson('/api/user/v1/refunds/'.$refund->id)->assertNotFound();
        $this->withHeader('X-Tenant-ID', (string) $this->tenantId)->actingAs($stranger, 'user-api')->getJson($noteUrl)->assertNotFound();
        $this->getJson('/api/user/v1/refunds/'.$refund->id)->assertNotFound();
    }

    public function test_a_second_call_for_the_same_refund_is_idempotent(): void
    {
        $order = $this->createPaidOrder('100.00');
        [$item] = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'tax_amount' => '10.00'],
        ]);
        $this->markInvoicePaid($this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-cn-002'));

        $refund = $this->createSettledRefund($order, [
            ['order_item_id' => (int) $item->id, 'amount' => '40.00', 'tax_amount' => '4.00'],
        ]);

        $first = $this->creditNotes->issueForRefund($refund);
        $second = $this->creditNotes->issueForRefund($refund->fresh());

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, CreditNote::where('refund_id', $refund->id)->count());
    }

    public function test_parent_invoice_moves_to_partially_credited_on_a_partial_refund(): void
    {
        $order = $this->createPaidOrder('100.00');
        [$item] = $this->createOrderItems($order, [
            ['line_total' => '100.00'],
        ]);
        $invoice = $this->markInvoicePaid(
            $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-cn-003'),
        );

        // Order-level ledger update mirrors what RefundService itself would
        // have committed before dispatching RefundSucceeded — verbatim
        // transcription depends on this being pre-populated, not recomputed.
        $order->forceFill(['refunded_total' => '40.00'])->save();

        $refund = $this->createSettledRefund($order, [
            ['order_item_id' => (int) $item->id, 'amount' => '40.00'],
        ]);

        $this->creditNotes->issueForRefund($refund);

        $this->assertSame(InvoiceStatus::PARTIALLY_CREDITED, $invoice->fresh()->status);
    }

    public function test_parent_invoice_moves_to_credited_once_fully_refunded(): void
    {
        $order = $this->createPaidOrder('100.00');
        [$item] = $this->createOrderItems($order, [
            ['line_total' => '100.00'],
        ]);
        $invoice = $this->markInvoicePaid(
            $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-cn-004'),
        );

        $order->forceFill(['refunded_total' => '100.00'])->save();

        $refund = $this->createSettledRefund($order, [
            ['order_item_id' => (int) $item->id, 'amount' => '100.00'],
        ]);

        $this->creditNotes->issueForRefund($refund);

        $this->assertSame(InvoiceStatus::CREDITED, $invoice->fresh()->status);
    }
}
