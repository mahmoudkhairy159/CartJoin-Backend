<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Jobs;

use App\Contracts\Tenancy\RunsWithoutTenancy;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\SupportTicket\App\Services\SupportTicketNotifications;

final class ProcessSupportTicketQueue implements RunsWithoutTenancy, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 90;

    public function handle(SupportTicketNotifications $notifications): void
    {
        $notifications->deliverPending();

        $ids = SupportTicket::query()->whereNotNull('tenant_id')->whereIn('status', SupportTicketStatus::openValues())
            ->where(function ($query): void {
                $query->where(fn ($q) => $q->whereNull('first_responded_at')->whereNull('first_response_breached_at')
                    ->where('first_response_due_at', '<=', now()))
                    ->orWhere(fn ($q) => $q->whereNull('resolution_breached_at')->where('resolution_due_at', '<=', now()));
            })->orderBy('id')->limit(200)->pluck('id');

        foreach ($ids as $id) {
            DB::transaction(function () use ($id, $notifications): void {
                $ticket = SupportTicket::query()->lockForUpdate()->find($id);
                if ($ticket === null || ! $notifications->recordSlaBreaches($ticket)) {
                    return;
                }
                $ticket->version++;
                $ticket->save();
            });
        }
    }
}
