<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\SupportTicket\App\Contracts\SupportTicketRepositoryInterface;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\SupportTicket\App\Services\SupportTicketNotifications;

final class ProcessSupportTicketQueue implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 90;

    public function handle(SupportTicketNotifications $notifications, SupportTicketRepositoryInterface $tickets): void
    {
        $notifications->deliverPending();

        foreach ($tickets->overdueTickets() as $candidate) {
            DB::transaction(function () use ($candidate, $notifications, $tickets): void {
                $ticket = $tickets->lockOpenTicket((int) $candidate->tenant_id, (int) $candidate->id);
                if ($ticket === null || ! $notifications->recordSlaBreaches($ticket)) {
                    return;
                }
                $ticket->version++;
                $tickets->saveTicket($ticket);
            });
        }
    }
}
