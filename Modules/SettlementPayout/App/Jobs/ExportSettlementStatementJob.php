<?php

declare(strict_types=1);

namespace Modules\SettlementPayout\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\SettlementPayout\App\Models\Settlement;

/**
 * Queued CSV statement export (REQ-058-016/020). Runs on the `exports`
 * queue, carries scalar scope, and re-checks scope against the persisted
 * statements when building the artifact — the caller must re-check scope/
 * permission again at artifact download time.
 */
class ExportSettlementStatementJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TenantAwareJob;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(
        public readonly int $tenantId,
        public readonly int $vendorId,
        public readonly int $currencyId,
        public readonly string $from,
        public readonly string $to,
        public readonly ?int $actorId,
        public readonly ?string $actorType,
    ) {
        $this->onQueue('exports');
    }

    public function handle(): void
    {
        // Scope re-checked at build time: only this tenant/vendor/currency/window.
        $settlements = Settlement::where('tenant_id', $this->tenantId)
            ->where('vendor_id', $this->vendorId)
            ->where('currency_id', $this->currencyId)
            ->where('period_start', '>=', $this->from)
            ->where('period_end', '<=', $this->to)
            ->with('lines')
            ->orderBy('period_start')
            ->get();

        $handle = tmpfile();
        fputcsv($handle, [
            'settlement_number', 'period_start', 'period_end', 'status',
            'gross_amount', 'commission_amount', 'net_amount', 'carry_forward_amount',
            'line_type', 'source_event_key', 'amount', 'effective_at',
        ]);

        foreach ($settlements as $settlement) {
            foreach ($settlement->lines as $line) {
                fputcsv($handle, [
                    $settlement->settlement_number,
                    $settlement->period_start,
                    $settlement->period_end,
                    $settlement->status?->value,
                    \Modules\BaseModule\App\Support\ExportMoney::format($settlement->gross_amount),
                    \Modules\BaseModule\App\Support\ExportMoney::format($settlement->commission_amount),
                    \Modules\BaseModule\App\Support\ExportMoney::format($settlement->net_amount),
                    \Modules\BaseModule\App\Support\ExportMoney::format($settlement->carry_forward_amount),
                    $line->line_type?->value,
                    $line->source_event_key,
                    \Modules\BaseModule\App\Support\ExportMoney::format($line->amount),
                    $line->effective_at,
                ]);
            }
        }

        $path = 'settlement-exports/'.$this->tenantId.'/'.uniqid('statement_', true).'.csv';
        Storage::disk(config('settlementpayout.export_disk', 'local'))->put(
            $path,
            rewind($handle) ? stream_get_contents($handle) : '',
        );
        fclose($handle);

        Log::info('SettlementPayout export completed', [
            'tenant_id' => $this->tenantId,
            'vendor_id' => $this->vendorId,
            'path' => $path,
            'rows' => $settlements->count(),
        ]);

        // Optional after-commit notification — guarded resolution, never fails the export.
        $this->notifyIfAvailable($path);
    }

    private function notifyIfAvailable(string $path): void
    {
        $notificationClass = config('settlementpayout.integrations.notification');
        if (is_string($notificationClass) && interface_exists($notificationClass)) {
            try {
                resolve($notificationClass);
            } catch (\Throwable $e) {
                Log::debug('SettlementPayout notification integration unavailable, skipping.', [
                    'reason' => $e->getMessage(),
                ]);
            }
        }
    }

    public function tags(): array
    {
        return ['tenant:'.$this->tenantId, 'vendor:'.$this->vendorId];
    }
}
