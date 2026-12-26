<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SupportTicket\App\Contracts\SupportTicketRepositoryInterface;
use Modules\SupportTicket\App\Enums\SupportTicketVisibility;
use Modules\SupportTicket\App\Models\SupportTicket;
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

        return $customer ? $ticket : $ticket->load(['activities' => fn ($query) => $query->orderBy('id')]);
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
}
