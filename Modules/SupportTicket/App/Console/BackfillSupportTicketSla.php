<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\SupportTicket\App\Models\SupportTicket;

final class BackfillSupportTicketSla extends Command
{
    protected $signature = 'support-tickets:backfill-sla {--apply : Initialize missing SLA clocks on open routed tickets}';

    protected $description = 'Preview or initialize the SLA clocks of open tickets that already have a store';

    public function handle(): int
    {
        $missing = SupportTicket::query()->whereNotNull('tenant_id')->whereIn('status', SupportTicketStatus::openValues())
            ->where(fn ($query) => $query->whereNull('first_response_due_at')->orWhereNull('resolution_due_at'));

        if (! $this->option('apply')) {
            $this->info('Tickets with missing SLA clocks: '.$missing->count());

            return self::SUCCESS;
        }

        $updated = 0;
        (clone $missing)->select('id')->chunkById(200, function ($tickets) use ($missing, &$updated): void {
            foreach ($tickets as $ticket) {
                $updated += DB::transaction(function () use ($ticket, $missing): int {
                    $current = (clone $missing)->lockForUpdate()->find($ticket->id);
                    if ($current === null) {
                        return 0;
                    }
                    $priority = $current->priority->value;
                    $start = $current->created_at ?? now();
                    $current->first_response_due_at ??= $start->copy()->addHours((int) config("supportticket.sla_hours.$priority.first_response", 24));
                    $current->resolution_due_at ??= $start->copy()->addHours((int) config("supportticket.sla_hours.$priority.resolution", 72));
                    if (filled($current->response)) {
                        $current->first_responded_at ??= $current->reviewed_at ?? $current->updated_at ?? $start;
                    }
                    $current->version++;
                    $current->save();

                    return 1;
                });
            }
        });
        $this->info("Initialized SLA clocks: {$updated}");

        return self::SUCCESS;
    }
}
