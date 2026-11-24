<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Barryvdh\DomPDF\PDF;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Invoice\App\Models\Invoice;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\Notification\App\Support\NotificationCopy;
use Throwable;

/**
 * Renders `resources/views/pdf/invoice.blade.php` to PDF and stores it on
 * `config('invoice.pdf_disk')`, then sets `invoices.pdf_path`.
 *
 * `barryvdh/laravel-dompdf` is flagged for the user to install via
 * `composer require barryvdh/laravel-dompdf` — NOT run automatically here.
 * The facade is resolved lazily (only inside handle(), never at class/file
 * load time) so the rest of the module — routes, other jobs, the test
 * suite's autoloading — is never blocked by the package being absent. If the
 * facade class does not exist yet, the job logs and retries later rather
 * than failing hard, so a queue worker started before `composer require`
 * still degrades gracefully instead of crashing.
 *
 * Never re-issues or re-numbers the invoice on retry — this job only ever
 * reads the already-persisted Invoice row and writes `pdf_path`.
 */
class RenderInvoicePdfJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 3;

    public int $uniqueFor = 900;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $invoiceId,
        public readonly string $trackingId,
    ) {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return $this->tenantId.':'.$this->invoiceId;
    }

    public function handle(): void
    {
        $invoice = Invoice::withDocumentStatus()->where('tenant_id', $this->tenantId)
            ->with(['items.translations', 'tenant', 'user', 'currency'])
            ->find($this->invoiceId);

        if ($invoice === null) {
            Log::warning('RenderInvoicePdfJob: invoice no longer exists, skipping.', [
                'invoice_id' => $this->invoiceId,
                'tracking_id' => $this->trackingId,
            ]);

            return;
        }

        // BE-2 item 1: a numberless DRAFT is not a legal document — it is
        // never rendered. The job only ever runs after finalisation (the
        // dispatched paths all key off finalize or the numbered download
        // endpoints); this guard keeps a stale queue payload harmless.
        if ($invoice->invoice_number === null) {
            Log::info('RenderInvoicePdfJob: invoice is still a numberless draft, skipping.', [
                'invoice_id' => $invoice->id,
                'tracking_id' => $this->trackingId,
            ]);

            return;
        }

        $disk = Storage::disk(config('invoice.pdf_disk', 'local'));
        if ($invoice->pdf_path && $disk->exists($invoice->pdf_path)) {
            return;
        }

        $pdfFacadeClass = 'Barryvdh\\DomPDF\\Facade\\Pdf';

        if (! class_exists($pdfFacadeClass)) {
            Log::warning('RenderInvoicePdfJob: barryvdh/laravel-dompdf is not installed yet — invoice PDF rendering skipped. Run `composer require barryvdh/laravel-dompdf`.', [
                'invoice_id' => $invoice->id,
                'tracking_id' => $this->trackingId,
            ]);

            return;
        }

        $locale = $this->localeFor($invoice);

        try {
            /** @var PDF $pdf */
            $pdf = $pdfFacadeClass::loadView('invoice::pdf.invoice', [
                'invoice' => $invoice,
                'locale' => $locale,
            ]);

            $path = "invoices/{$invoice->tenant_id}/{$invoice->invoice_number}.pdf";

            if (! $disk->put($path, $pdf->output())) {
                throw new \RuntimeException('Invoice PDF storage write did not complete.');
            }

            DB::transaction(function () use ($invoice, $path): void {
                $invoice->forceFill(['pdf_path' => $path])->save();

                if ($invoice->user !== null) {
                    app(NotificationServiceInterface::class)->sendToUser($invoice->user, '', '', ['database', 'email'], [
                        '_notification_tenant_id' => $this->tenantId,
                        '_notification_source_key' => "invoice:{$invoice->id}:pdf-ready",
                        'type' => 'invoice_available',
                        'invoice_id' => $invoice->id,
                        'url' => '/account/invoices/'.$invoice->id,
                        'translations' => NotificationCopy::commerce('invoice_available', ['number' => $invoice->invoice_number]),
                    ]);
                }
            });
        } catch (Throwable $e) {
            Log::error('RenderInvoicePdfJob: failed to render invoice PDF.', [
                'invoice_id' => $invoice->id,
                'tracking_id' => $this->trackingId,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Buyer's locale from `User.preferable_language`, falling back to the
     * tenant's default app locale (REQ-078-005).
     */
    protected function localeFor(Invoice $invoice): string
    {
        $userLocale = $invoice->user?->preferable_language;

        if (is_string($userLocale) && $userLocale !== '') {
            return $userLocale;
        }

        return (string) config('app.locale', 'en');
    }
}
