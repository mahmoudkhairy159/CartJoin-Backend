<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Modules\Invoice\App\Models\Invoice;

/**
 * Reuses the project's existing queued-export convention (mirrors
 * GiftCard\App\Jobs\ExportGiftCardsJob): a CSV streamed to `local` storage
 * under a tenant-scoped path. Excel export is out of scope per spec (deferred
 * to the existing queued-export convention's baseline format).
 */
final class ExportInvoicesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    /**
     * @param  array<string, mixed>  $filters
     */
    public function __construct(
        public readonly int $tenantId,
        public readonly string $exportId,
        public readonly array $filters = [],
    ) {
        $this->onQueue('exports');
    }

    public function handle(): void
    {
        $stream = fopen('php://temp', 'w+');

        fputcsv($stream, ['invoice_number', 'status', 'currency_id', 'subtotal', 'tax_total', 'grand_total', 'amount_paid', 'amount_credited', 'amount_due', 'issued_at']);

        Invoice::where('tenant_id', $this->tenantId)
            ->filter($this->filters)
            ->orderBy('id')
            ->chunk(500, function ($rows) use ($stream): void {
                foreach ($rows as $invoice) {
                    fputcsv($stream, array_map([$this, 'safe'], [
                        // BE-2 item 1: numberless drafts export an empty number.
                        (string) $invoice->invoice_number,
                        $invoice->status?->label() ?? (string) $invoice->status,
                        (string) $invoice->currency_id,
                        \Modules\BaseModule\App\Support\ExportMoney::format($invoice->subtotal),
                        \Modules\BaseModule\App\Support\ExportMoney::format($invoice->tax_total),
                        \Modules\BaseModule\App\Support\ExportMoney::format($invoice->grand_total),
                        \Modules\BaseModule\App\Support\ExportMoney::format($invoice->amount_paid),
                        \Modules\BaseModule\App\Support\ExportMoney::format($invoice->amount_credited),
                        \Modules\BaseModule\App\Support\ExportMoney::format($invoice->amount_due),
                        (string) $invoice->issued_at,
                    ]));
                }
            });

        rewind($stream);
        Storage::disk('local')->put('invoice-exports/'.$this->tenantId.'/'.$this->exportId.'.csv', stream_get_contents($stream));
        fclose($stream);
    }

    /**
     * Guards against CSV-injection when a cell value opens with a formula
     * trigger character.
     */
    private function safe(string $value): string
    {
        return preg_match('/^[=+\-@]/', $value) === 1
            && ! preg_match('/^-?[\d,]+\.\d{2}$/D', $value) ? "'".$value : $value;
    }
}
