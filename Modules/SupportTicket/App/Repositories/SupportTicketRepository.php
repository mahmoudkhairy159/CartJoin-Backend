<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Admin\App\Models\Admin;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\Order\App\Models\Order;
use Modules\SupportTicket\App\Contracts\SupportTicketRepositoryInterface;
use Modules\SupportTicket\App\Enums\SupportTicketStatus;
use Modules\SupportTicket\App\Enums\SupportTicketVisibility;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\SupportTicket\App\Models\SupportTicketAttachment;
use Modules\SupportTicket\App\Models\SupportTicketMessage;
use Modules\TenantAdmin\App\Models\TenantAdmin;
use Modules\User\App\Models\TenantCustomer;
use Modules\User\App\Models\User;

class SupportTicketRepository extends CustomBaseRepository implements SupportTicketRepositoryInterface
{
    public function model(): string
    {
        return SupportTicket::class;
    }

    public function scopedQuery(?int $tenantId, ?int $customerId = null): Builder
    {
        return SupportTicket::query()
            ->when($tenantId !== null, fn (Builder $query) => $query->where('tenant_id', $tenantId))
            ->when($customerId !== null, fn (Builder $query) => $query->where('creator_type', User::class)->where('creator_id', $customerId));
    }

    public function withUnread(Builder $tickets, Model $viewer): Builder
    {
        $unread = DB::table('support_ticket_messages as message')
            ->selectRaw('1')
            ->whereColumn('message.ticket_id', 'support_tickets.id')
            ->whereRaw('(message.tenant_id = support_tickets.tenant_id OR (message.tenant_id IS NULL AND support_tickets.tenant_id IS NULL))')
            ->when($viewer instanceof User, fn ($query) => $query->where('message.visibility', SupportTicketVisibility::PUBLIC->value))
            ->where(fn ($query) => $query->whereNull('message.author_type')
                ->orWhereNull('message.author_id')
                ->orWhere('message.author_type', '!=', $viewer::class)
                ->orWhere('message.author_id', '!=', $viewer->getKey()))
            ->whereNotExists(DB::table('support_ticket_reads as receipt')
                ->selectRaw('1')
                ->whereColumn('receipt.ticket_id', 'message.ticket_id')
                ->where('receipt.viewer_type', $viewer::class)
                ->where('receipt.viewer_id', $viewer->getKey())
                ->whereColumn('receipt.last_message_id', '>=', 'message.id'))
            ->limit(1);

        return $tickets->addSelect(['unread' => $unread]);
    }

    public function markRead(SupportTicket $ticket, Model $viewer, int $messageId): void
    {
        $message = $ticket->messages()
            ->where('tenant_id', $ticket->tenant_id)
            ->when($viewer instanceof User, fn ($query) => $query->where('visibility', SupportTicketVisibility::PUBLIC->value))
            ->findOrFail($messageId);

        $key = ['ticket_id' => $ticket->id, 'viewer_type' => $viewer::class, 'viewer_id' => $viewer->getKey()];
        $receipts = DB::table('support_ticket_reads');
        $cursor = (clone $receipts)->where($key)->value('last_message_id');
        if ((int) $cursor < $message->id) {
            $receipts->updateOrInsert($key, ['last_message_id' => $message->id]);
        }
    }

    public function detail(SupportTicket $ticket, bool $customer): SupportTicket
    {
        $visible = function ($query) use ($ticket, $customer): void {
            $query->where('tenant_id', $ticket->tenant_id);
            if ($customer) {
                $query->where('visibility', SupportTicketVisibility::PUBLIC->value);
            }
        };

        $ticket->load([
            'messages' => function ($query) use ($visible): void {
                $visible($query);
                $query->orderBy('id');
            },
            'attachments' => function ($query) use ($visible): void {
                $visible($query);
                $query->orderBy('id');
            },
        ]);

        return $customer ? $ticket : $ticket->load(['creator', 'activities' => fn ($query) => $query->orderBy('id')]);
    }

    public function queryForExport(array $filters = []): Builder
    {
        return $this->model
            ->select([
                'id',
                'tenant_id',
                'subject',
                'description',
                'image',
                'creator_id',
                'creator_type',
                'assigned_id',
                'assigned_type',
                'status',
                'priority',
                'response',
                'reviewed_by',
                'reviewed_at',
                'created_at',
                'updated_at',
            ])
            ->filter($filters)
            ->orderBy('id', 'asc');
    }

    public function assertOrderOwned(int $tenantId, int $customerId, int $orderId): void
    {
        Order::query()->where('tenant_id', $tenantId)->where('user_id', $customerId)->findOrFail($orderId, ['id']);
    }

    public function createTicket(int $tenantId, User $customer, array $attributes): SupportTicket
    {
        $ticket = new SupportTicket([
            'tenant_id' => $tenantId,
            'creator_type' => User::class,
            'creator_id' => $customer->id,
        ] + $attributes);
        $this->saveTicket($ticket);

        return $ticket;
    }

    public function saveTicket(SupportTicket $ticket): void
    {
        if (! $ticket->save()) {
            throw new \RuntimeException('Support ticket could not be saved.');
        }
    }

    public function addMessage(SupportTicket $ticket, array $attributes): SupportTicketMessage
    {
        $message = $ticket->messages()->make(['tenant_id' => $ticket->tenant_id] + $attributes);
        if (! $message->save()) {
            throw new \RuntimeException('Support ticket message could not be saved.');
        }

        return $message;
    }

    public function addAttachment(SupportTicket $ticket, array $attributes): void
    {
        $attachment = $ticket->attachments()->make(['tenant_id' => $ticket->tenant_id] + $attributes);
        if (! $attachment->save()) {
            throw new \RuntimeException('Support ticket attachment could not be saved.');
        }
    }

    public function hasStoredAttachment(string $disk, string $path): bool
    {
        return SupportTicketAttachment::query()->where('disk', $disk)->where('path', $path)->exists();
    }

    public function attachment(SupportTicket $ticket, int $attachmentId, bool $customer): SupportTicketAttachment
    {
        $file = $ticket->attachments()->where('tenant_id', $ticket->tenant_id)
            ->when($customer, fn ($query) => $query->where('visibility', SupportTicketVisibility::PUBLIC->value))
            ->findOrFail($attachmentId);
        if ($file->support_ticket_message_id !== null) {
            $ticket->messages()->where('tenant_id', $ticket->tenant_id)
                ->when($customer, fn ($query) => $query->where('visibility', SupportTicketVisibility::PUBLIC->value))
                ->findOrFail($file->support_ticket_message_id, ['id']);
        }

        return $file;
    }

    public function assignee(?string $type, int $id, ?int $tenantId): ?Model
    {
        if ($type === 'admin') {
            return Admin::query()->with('role')->where('is_active', 1)->where('blocked', 0)->find($id);
        }

        if ($type === 'tenant_admin' && $tenantId !== null) {
            return TenantAdmin::query()->with('role')->eligible()->where('tenant_id', $tenantId)
                ->whereHas('role', fn ($query) => $query->where('tenant_id', $tenantId))
                ->where('branch_access_restricted', 0)->find($id);
        }

        return null;
    }

    public function legacyCustomer(int $tenantId, int $customerId): bool
    {
        return TenantCustomer::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('user_id', $customerId)->exists();
    }

    public function orderLinks(SupportTicket $ticket): Collection
    {
        return $ticket->links()->whereIn('linkable_type', ['order', Order::class])->get();
    }

    /** Legacy routing discovers a single owner from the customer's linked orders across stores. */
    public function legacyOrders(int $customerId, Collection $links): Collection
    {
        return Order::withoutGlobalScopes()->where('user_id', $customerId)
            ->whereIn('id', $links->pluck('linkable_id'))->get(['id', 'tenant_id'])->keyBy('id');
    }

    public function routeChildren(SupportTicket $ticket, int $tenantId): void
    {
        foreach ([$ticket->messages(), $ticket->attachments(), $ticket->links()] as $children) {
            abort_if((clone $children)->whereNotNull('tenant_id')->where('tenant_id', '!=', $tenantId)->exists(),
                409, __('supportticket::app.errors.routing-conflict'));
            $children->whereNull('tenant_id')->update(['tenant_id' => $tenantId]);
        }
    }

    public function unrouted(): Builder
    {
        return SupportTicket::query()->whereNull('tenant_id');
    }

    public function missingClocks(): Builder
    {
        return $this->openTickets()->where(fn ($query) => $query->whereNull('first_response_due_at')->orWhereNull('resolution_due_at'));
    }

    public function overdueTickets(): Collection
    {
        return $this->openTickets()->where(function ($query): void {
            $query->where(fn ($q) => $q->whereNull('first_responded_at')->whereNull('first_response_breached_at')
                ->where('first_response_due_at', '<=', now()))
                ->orWhere(fn ($q) => $q->whereNull('resolution_breached_at')->where('resolution_due_at', '<=', now()));
        })->orderBy('id')->limit(200)->get(['id', 'tenant_id']);
    }

    public function lockOpenTicket(int $tenantId, int $ticketId): ?SupportTicket
    {
        return $this->openTickets()->where('tenant_id', $tenantId)->lockForUpdate()->find($ticketId);
    }

    private function openTickets(): Builder
    {
        return SupportTicket::query()->whereNotNull('tenant_id')->whereIn('status', SupportTicketStatus::openValues());
    }
}
