<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\SupportTicket\App\Models\SupportTicket;

interface SupportTicketRepositoryInterface extends CrudRepositoryInterface
{
    public function scopedQuery(?int $tenantId, ?int $customerId = null): Builder;

    public function withUnread(Builder $tickets, Model $viewer): Builder;

    public function markRead(SupportTicket $ticket, Model $viewer, int $messageId): void;

    public function detail(SupportTicket $ticket, bool $customer): SupportTicket;
}
