<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Jobs;

use Barryvdh\DomPDF\PDF;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Invoice\App\Models\CreditNote;
use Throwable;

/**
 * Sibling to RenderInvoicePdfJob (same graceful-degradation-if-dompdf-absent
 * behaviour): renders `resources/views/pdf/credit-note.blade.php` and sets
 * `credit_notes.pdf_path`. Never re-issues or re-numbers the credit note.
 */
class RenderCreditNotePdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $creditNoteId,
        public readonly string $trackingId,
    ) {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $creditNote = CreditNote::with(['items', 'invoice'])->find($this->creditNoteId);

        if ($creditNote === null) {
            Log::warning('RenderCreditNotePdfJob: credit note no longer exists, skipping.', [
                'credit_note_id' => $this->creditNoteId,
                'tracking_id' => $this->trackingId,
            ]);

            return;
        }

        $pdfFacadeClass = 'Barryvdh\\DomPDF\\Facade\\Pdf';

        if (! class_exists($pdfFacadeClass)) {
            Log::warning('RenderCreditNotePdfJob: barryvdh/laravel-dompdf is not installed yet — credit note PDF rendering skipped.', [
                'credit_note_id' => $creditNote->id,
                'tracking_id' => $this->trackingId,
            ]);

            return;
        }

        try {
            /** @var PDF $pdf */
            $pdf = $pdfFacadeClass::loadView('invoice::pdf.credit-note', [
                'creditNote' => $creditNote,
                'locale' => (string) config('app.locale', 'en'),
            ]);

            $disk = config('invoice.pdf_disk', 'local');
            $path = "credit-notes/{$creditNote->tenant_id}/{$creditNote->credit_note_number}.pdf";

            Storage::disk($disk)->put($path, $pdf->output());

            $creditNote->forceFill(['pdf_path' => $path])->save();
        } catch (Throwable $e) {
            Log::error('RenderCreditNotePdfJob: failed to render credit note PDF.', [
                'credit_note_id' => $creditNote->id,
                'tracking_id' => $this->trackingId,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }
}
