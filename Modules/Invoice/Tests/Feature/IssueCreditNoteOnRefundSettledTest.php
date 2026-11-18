<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Modules\Currency\App\Models\Currency;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Models\CreditNote;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Tenant\App\Models\Tenant;
use Modules\User\App\Models\User;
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
        $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-cn-001');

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
        $invoice = $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'credit-note-customer-display');
        $refund = $this->createSettledRefund($order, [['order_item_id' => $item->id, 'amount' => '25.00', 'tax_amount' => '0.00']]);
        $note = $this->creditNotes->issueForRefund($refund);
        $buyer = User::findOrFail($order->user_id);
        config(['tenancy.enabled' => true]);
        $token = Auth::guard('user-api')->login($buyer);
        $this->withHeader('X-Tenant-ID', (string) $this->tenantId)->withToken($token);
        $this->getJson('/api/user/v1/credit-notes')->assertOk()
            ->assertJsonPath('data.data.0.credit_note_number', $note->credit_note_number)
            ->assertJsonPath('data.data.0.invoice_number', $invoice->invoice_number)
            ->assertJsonPath('data.data.0.grand_total', '25.00')
            ->assertJsonPath('data.data.0.currency', 'USD');
        $other = Tenant::factory()->create();
        $this->withHeader('X-Tenant-ID', (string) $other->id)->getJson('/api/user/v1/credit-notes')->assertOk()->assertJsonCount(0, 'data.data');
    }

    public function test_a_second_call_for_the_same_refund_is_idempotent(): void
    {
        $order = $this->createPaidOrder('100.00');
        [$item] = $this->createOrderItems($order, [
            ['line_total' => '100.00', 'tax_amount' => '10.00'],
        ]);
        $this->invoices->issueForOrders([$order->fresh()], (int) $order->user_id, 'idem-cn-002');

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
