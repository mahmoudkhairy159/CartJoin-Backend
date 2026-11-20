<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Jobs;

use App\Jobs\Middleware\InitializeTenancyForJob;
use Barryvdh\DomPDF\PDF;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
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
        public readonly int $tenantId,
        public readonly int $creditNoteId,
        public readonly string $trackingId,
    ) {
        $this->onQueue('default');
    }

    /** @return list<InitializeTenancyForJob> */
    public function middleware(): array
    {
        if (! isset($this->tenantId)) {
            // Older queue payloads identify the note by its global primary key.
            $legacyTenantId = DB::table('credit_notes')->where('id', $this->creditNoteId)->value('tenant_id');
            if ($legacyTenantId === null) {
                return [];
            }
            $this->tenantId = (int) $legacyTenantId;
        }

        return [new InitializeTenancyForJob($this->tenantId)];
    }

    public function handle(): void
    {
        $creditNote = isset($this->tenantId)
            ? CreditNote::where('tenant_id', $this->tenantId)
                ->with(['items', 'invoice' => fn ($invoice) => $invoice->where('tenant_id', $this->tenantId)->with('user')])
                ->find($this->creditNoteId)
            : null;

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
            // BE-2 item 7: the credit-note PDF is bilingual, using the same
            // locale handling as the invoice PDF — the buyer's
            // `preferable_language`, falling back to the app locale.
            $locale = $this->localeFor($creditNote);

            $pdf = $pdfFacadeClass::loadView('invoice::pdf.credit-note', [
                'creditNote' => $creditNote,
                'locale' => $locale,
            ]);

            $disk = config('invoice.pdf_disk', 'local');
            $path = "credit-notes/{$creditNote->tenant_id}/{$creditNote->credit_note_number}.pdf";

            if (! Storage::disk($disk)->put($path, $pdf->output())) {
                throw new \RuntimeException('Credit note PDF storage write did not complete.');
            }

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

    /**
     * Buyer's locale from `User.preferable_language` (via the corrected
     * invoice), falling back to the tenant's default app locale — the same
     * rule `RenderInvoicePdfJob` applies.
     */
    protected function localeFor(CreditNote $creditNote): string
    {
        $userLocale = $creditNote->invoice?->user?->preferable_language;

        if (is_string($userLocale) && $userLocale !== '') {
            return $userLocale;
        }

        return (string) config('app.locale', 'en');
    }
}
