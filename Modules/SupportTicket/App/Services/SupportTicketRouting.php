<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Services;

use Illuminate\Database\Eloquent\Model;
use Modules\Order\App\Models\Order;
use Modules\SupportTicket\App\Enums\SupportTicketActivityType;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\User\App\Models\User;

final class SupportTicketRouting
{
    public function __construct(private readonly SupportTicketNotifications $notifications) {}

    /** @return array{tenant_id:int,order_id:?int}|null */
    public function orderEvidence(SupportTicket $ticket): ?array
    {
        $links = $ticket->links()->whereIn('linkable_type', ['order', Order::class])->get();
        if ($links->isEmpty()) {
            return null;
        }
        abort_if($ticket->creator_type !== User::class || $ticket->creator_id === null
            || $links->contains(fn ($link) => $link->linkable_id === null), 409, __('supportticket::app.errors.routing-conflict'));
        $orders = Order::withoutGlobalScopes()->where('user_id', $ticket->creator_id)
            ->whereIn('id', $links->pluck('linkable_id'))->get()->keyBy('id');
        $tenants = $orders->pluck('tenant_id')->unique();
        $conflict = $tenants->count() !== 1 || $tenants->first() === null || $links->contains(function ($link) use ($orders) {
            $order = $orders->get($link->linkable_id);

            return $order === null || ($link->tenant_id !== null && (int) $link->tenant_id !== (int) $order->tenant_id);
        });
        abort_if($conflict, 409, __('supportticket::app.errors.routing-conflict'));

        return ['tenant_id' => (int) $tenants->first(), 'order_id' => $orders->count() === 1 ? (int) $orders->first()->id : null];
    }

    public function route(SupportTicket $ticket, int $tenantId, ?Model $actor, string $reason, ?int $orderId = null): void
    {
        abort_unless($ticket->tenant_id === null, 409, __('supportticket::app.errors.already-routed'));
        foreach ([$ticket->messages(), $ticket->attachments(), $ticket->links()] as $children) {
            abort_if((clone $children)->whereNotNull('tenant_id')->where('tenant_id', '!=', $tenantId)->exists(),
                409, __('supportticket::app.errors.routing-conflict'));
            $children->whereNull('tenant_id')->update(['tenant_id' => $tenantId]);
        }

        $ticket->tenant_id = $tenantId;
        $ticket->order_id = $orderId;
        // Legacy assignee and review attribution cannot safely be inferred after changing ownership.
        $ticket->assigned_id = null;
        $ticket->assigned_type = null;
        $ticket->version++;
        if ($ticket->status->isOpen()) {
            $priority = $ticket->priority->value;
            $ticket->first_response_due_at = now()->addHours((int) config("supportticket.sla_hours.$priority.first_response", 24));
            $ticket->resolution_due_at = now()->addHours((int) config("supportticket.sla_hours.$priority.resolution", 72));
        }

        $ticket->save();
        $activity = $this->notifications->record($ticket, $actor, SupportTicketActivityType::ROUTED, ['tenant_id' => $tenantId, 'reason' => $reason]);
        if ($ticket->status->isOpen()) {
            $this->notifications->enqueue($ticket, $activity, 'routed', staff: true);
        }
    }
}
