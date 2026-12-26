<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\Notification\App\Contracts\NotificationServiceInterface;
use Modules\SupportTicket\App\Contracts\SupportTicketOutboxRepositoryInterface;
use Modules\SupportTicket\App\Contracts\SupportTicketRepositoryInterface;
use Modules\SupportTicket\App\Enums\SupportTicketActivityType as Activity;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\SupportTicket\App\Models\SupportTicketActivity;
use Modules\SupportTicket\App\Support\SupportTicketActors;
use Modules\TenantAdmin\App\Contracts\TenantAdminServiceInterface;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\User;

final class SupportTicketNotifications
{
    public function __construct(
        private readonly TenantAdminServiceInterface $tenantAdmins,
        private readonly NotificationServiceInterface $notifications,
        private readonly SupportTicketRepositoryInterface $tickets,
        private readonly SupportTicketOutboxRepositoryInterface $outbox,
    ) {}

    public function record(SupportTicket $ticket, ?Model $actor, Activity $type, array $details = []): SupportTicketActivity
    {
        return $this->outbox->recordActivity($ticket, [
            'type' => $type,
            'actor_type' => $actor === null ? null : $actor::class,
            'actor_id' => $actor?->getKey(),
            'details' => $details,
            'created_at' => now(),
        ]);
    }

    public function enqueue(
        SupportTicket $ticket,
        SupportTicketActivity $activity,
        string $event,
        bool $customer = false,
        bool $staff = false,
        bool $platform = false,
        ?Model $exclude = null,
        bool $includeCustomerActor = false,
    ): void {
        $recipients = collect();
        if ($customer && $ticket->tenant_id !== null && $ticket->creator_type === User::class && $ticket->creator_id !== null) {
            $owner = $this->outbox->owner((int) $ticket->creator_id);
            if ($owner !== null) {
                $recipients->push($owner);
            }
        }
        if ($staff) {
            $assignee = $ticket->assigned_id === null ? null : $this->tickets->assignee(
                SupportTicketActors::type($ticket->assigned_type), $ticket->assigned_id, $ticket->tenant_id);
            if ($assignee !== null && $assignee->hasPermission('support-tickets.show')) {
                $recipients->push($assignee);
            } elseif ($ticket->tenant_id !== null) {
                $eligible = $this->tenantAdmins->notificationRecipients($ticket->tenant_id, 'support-tickets.show')
                    ->reject(fn (TenantAdmin $admin) => $admin->branch_access_restricted);
                $recipients = $recipients->concat($eligible);
                $platform = $platform || $eligible->isEmpty();
            } else {
                $platform = true;
            }
        }
        if ($platform) {
            $recipients = $recipients->concat($this->outbox->activeAdmins()
                ->filter(fn (Admin $admin) => $admin->hasPermission('support-tickets.show')));
        }

        $rows = $recipients->reject(fn (Model $actor) => $exclude?->is($actor) && ! ($includeCustomerActor && $actor instanceof User))
            ->unique(fn (Model $actor) => $actor::class.':'.$actor->getKey())
            ->map(fn (Model $actor): array => [
                'activity_id' => $activity->id,
                'recipient_id' => $actor->getKey(),
                'recipient_type' => $actor::class,
                'event' => $event,
                'available_at' => now(),
                'created_at' => now(),
            ])->all();
        if ($rows !== []) {
            $this->outbox->enqueue($rows);
        }
    }

    public function deliverPending(): void
    {
        $ids = $this->outbox->pendingIds();
        foreach ($ids as $id) {
            try {
                DB::transaction(function () use ($id): void {
                    $entry = $this->outbox->lockPending((int) $id);
                    if ($entry === null) {
                        return;
                    }
                    $ticket = $this->outbox->ticketForActivity((int) $entry->activity_id);
                    if ($ticket !== null && $this->canReceive($ticket, $entry->recipient_type, (int) $entry->recipient_id)) {
                        $translations = [];
                        foreach (['en', 'ar'] as $locale) {
                            $translations[$locale] = [
                                'title' => __('supportticket::app.notifications.title', ['id' => $ticket->id], $locale),
                                'message' => __('supportticket::app.notifications.'.$entry->event, [], $locale),
                            ];
                        }
                        $this->notifications->storeSupportTicketInbox($ticket->tenant_id, $entry->recipient_type,
                            $entry->recipient_id, $ticket->id, $entry->event, $translations);
                    }
                    $this->outbox->markDelivered((int) $entry->id);
                });
            } catch (\Throwable $exception) {
                report($exception);
                $this->outbox->retryLater((int) $id);
            }
        }
    }

    // Called while the ticket is locked, including during reply and resolution.
    public function recordSlaBreaches(SupportTicket $ticket): bool
    {
        if ($ticket->tenant_id === null || ! $ticket->status->isOpen()) {
            return false;
        }
        $now = now();
        $first = $ticket->first_responded_at === null && $ticket->first_response_breached_at === null
            && $ticket->first_response_due_at?->lte($now);
        $resolution = $ticket->resolution_breached_at === null && $ticket->resolution_due_at?->lte($now);
        if (! $first && ! $resolution) {
            return false;
        }

        if ($first) {
            $ticket->first_response_breached_at = $now;
        }
        if ($resolution) {
            $ticket->resolution_breached_at = $now;
        }
        $ticket->escalated_at ??= $now;
        $activity = $this->record($ticket, null, Activity::SLA_BREACHED, ['first_response' => $first, 'resolution' => $resolution]);
        $this->enqueue($ticket, $activity, 'sla_breached', staff: true, platform: true);

        return true;
    }

    private function canReceive(SupportTicket $ticket, string $type, int $id): bool
    {
        if ($type === User::class) {
            return $ticket->tenant_id !== null && $ticket->creator_type === User::class && (int) $ticket->creator_id === $id
                && $this->outbox->canNotifyCustomer($id);
        }

        return $this->tickets->assignee(SupportTicketActors::type($type), $id, $ticket->tenant_id)?->hasPermission('support-tickets.show') ?? false;
    }
}
