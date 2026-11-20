<?php

declare(strict_types=1);

namespace Modules\Invoice\App\Jobs;

use App\Jobs\Concerns\TenantAwareJob;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Invoice\App\Contracts\CreditNoteServiceInterface;
use Modules\Refund\App\Enums\RefundStatus;
use Modules\Refund\App\Models\Refund;
use Throwable;

/**
 * BE-2 item 4: every settled refund gets a credit note — guaranteed.
 *
 * The `IssueCreditNoteOnRefundSettled` listener is the primary path; this
 * sweeper is the reliability net for anything it permanently missed
 * (exhausted retries, a restart at the wrong moment, a dropped event).
 * Runs every 15 minutes (bootstrap/app.php), fanned out per tenant on the
 * `maintenance` queue, and picks up refunds that succeeded more than 5
 * minutes ago and still have no credit note.
 *
 * `issueForRefund` is idempotent (source-scoped unique index), so a race
 * against the listener collapses to a single credit note.
 */
final class EnsureCreditNotesForSettledRefundsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TenantAwareJob;

    public int $tries = 3;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $tenantId)
    {
        $this->onQueue('maintenance');
    }

    public function uniqueId(): string
    {
        return (string) $this->tenantId;
    }

    public function handle(CreditNoteServiceInterface $creditNotes): void
    {
        // Succeeded more than 5 minutes ago, no credit note for this refund
        // source yet (LEFT JOIN keeps the sweep a single indexed query).
        $stale = Refund::query()
            ->where('refunds.tenant_id', $this->tenantId)
            ->where('refunds.status', RefundStatus::SUCCEEDED->value)
            ->where('refunds.settled_at', '<', now()->subMinutes(5))
            ->leftJoin('credit_notes', function ($join): void {
                $join->on('credit_notes.source_id', '=', 'refunds.id')
                    ->where('credit_notes.source_type', 1) // CreditNoteSource::REFUND
                    ->whereColumn('credit_notes.tenant_id', 'refunds.tenant_id');
            })
            ->whereNull('credit_notes.id')
            ->orderBy('refunds.id')
            ->limit(200)
            ->get(['refunds.id']);

        foreach ($stale as $row) {
            $refund = Refund::query()->where('tenant_id', $this->tenantId)->find($row->id);
            if ($refund === null) {
                continue;
            }

            try {
                $creditNotes->issueForRefund($refund);
            } catch (Throwable $e) {
                // A refund whose invoice is never creditable must not block
                // the sweep for everyone else — log and move on.
                Log::warning('EnsureCreditNotesForSettledRefundsJob: credit note issuance failed for refund.', [
                    'tenant_id' => $this->tenantId,
                    'refund_id' => (int) $refund->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($stale->isNotEmpty()) {
            Log::info('EnsureCreditNotesForSettledRefundsJob: swept settled refunds without credit notes.', [
                'tenant_id' => $this->tenantId,
                'count' => $stale->count(),
            ]);
        }
    }
}
