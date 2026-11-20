<?php

declare(strict_types=1);

namespace Modules\Invoice\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Modules\Invoice\App\Contracts\InvoiceServiceInterface;
use Modules\Invoice\App\Enums\InvoiceStatus;
use Modules\Invoice\App\Http\Resources\User\Invoice\BaseInvoiceResource;
use Modules\Invoice\App\Jobs\RenderInvoicePdfJob;
use Modules\Invoice\App\Models\Invoice;
use Modules\Invoice\Tests\Feature\Concerns\BuildsInvoiceFixtures;
use Modules\Payment\App\Enums\PaymentStatus;
use Modules\Payment\App\Models\Payment;
use Tests\TestCase;

final class InvoiceDocumentLabelTest extends TestCase
{
    use BuildsInvoiceFixtures;
    use RefreshDatabase;

    public function test_fresh_document_titles_follow_the_recorded_invoice_state_and_locale(): void
    {
        $invoice = new Invoice(['invoice_number' => 'INV-202611-000001']);
        $invoice->setAttribute('document_payment_captured', false);
        $invoice->setRelation('items', collect());
        $cases = [
            [InvoiceStatus::ISSUED, 'en', 'Unpaid invoice'],
            [InvoiceStatus::PAID, 'en', 'Paid invoice'],
            [InvoiceStatus::PARTIALLY_PAID, 'en', 'Partially paid invoice'],
            [InvoiceStatus::CANCELLED, 'en', 'Cancelled invoice'],
            [InvoiceStatus::ISSUED, 'ar', 'فاتورة غير مدفوعة'],
        ];
        foreach ($cases as [$status, $locale, $label]) {
            $invoice->status = $status;
            $html = view('invoice::pdf.invoice', compact('invoice', 'locale'))->render();
            self::assertStringContainsString('<h1>'.$label.'</h1>', $html);
            self::assertStringContainsString('INV-202611-000001', $html);
        }
    }

    public function test_verified_capture_labels_the_document_paid_before_the_invoice_listener_runs(): void
    {
        $this->setUpInvoiceFixtures();
        $order = $this->createPaidOrder('25.00');
        $this->createOrderItems($order, [['line_total' => '25.00']]);
        $service = app(InvoiceServiceInterface::class);
        $invoice = $service->issueForOrders([$order->fresh()], $order->user_id, 'capture-label');
        $invoice = $service->finalize($invoice);
        $before = Invoice::withDocumentStatus()->findOrFail($invoice->id);
        self::assertSame(InvoiceStatus::ISSUED, $before->documentStatus());

        Payment::factory()->create([
            'tenant_id' => $this->tenantId, 'invoice_id' => $invoice->id, 'order_id' => null,
            'currency_id' => $invoice->currency_id, 'amount' => '25.00', 'status' => PaymentStatus::PAID,
        ]);

        $invoice = Invoice::withDocumentStatus()->with('items')->findOrFail($invoice->id);
        $payload = (new BaseInvoiceResource($invoice))->resolve(Request::create('/'));
        self::assertSame(InvoiceStatus::ISSUED->value, $payload['status']);
        self::assertSame(InvoiceStatus::PAID->value, $payload['document_status']);
        $html = view('invoice::pdf.invoice', ['invoice' => $invoice, 'locale' => 'en'])->render();
        self::assertStringContainsString('<h1>Paid invoice</h1>', $html);
        self::assertStringNotContainsString('<h1>Unpaid invoice</h1>', $html);
    }

    public function test_a_numbered_invoice_with_a_stored_pdf_keeps_the_same_bytes_after_payment(): void
    {
        $this->setUpInvoiceFixtures();
        $order = $this->createPaidOrder('25.00');
        $this->createOrderItems($order, [['line_total' => '25.00']]);
        $service = app(InvoiceServiceInterface::class);
        $invoice = $service->issueForOrders([$order->fresh()], $order->user_id, 'existing-pdf');
        $invoice = $service->finalize($invoice);
        $disk = Storage::fake(config('invoice.pdf_disk', 'local'));
        $path = 'invoices/stored-original.pdf';
        $original = '%PDF-1.4 original-document';
        $disk->put($path, $original);
        $invoice->update(['pdf_path' => $path]);
        $this->markInvoicePaid($invoice);

        (new RenderInvoicePdfJob($this->tenantId, $invoice->id, 'preserve-original'))->handle();

        self::assertSame($original, $disk->get($path));
        self::assertSame($path, $invoice->fresh()->pdf_path);
        self::assertSame($invoice->invoice_number, $invoice->fresh()->invoice_number);
    }
}
