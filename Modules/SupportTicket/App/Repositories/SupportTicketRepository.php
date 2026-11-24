<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Repositories;

use Illuminate\Database\Eloquent\Builder;
use Modules\BaseModule\App\Repositories\CustomBaseRepository;
use Modules\SupportTicket\App\Enums\SupportTicketVisibility;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\User\App\Models\User;

class SupportTicketRepository extends CustomBaseRepository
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
