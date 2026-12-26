<?php

declare(strict_types=1);

namespace Modules\SupportTicket\App\Contracts;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Modules\BaseModule\App\Contracts\CrudRepositoryInterface;
use Modules\SupportTicket\App\Models\SupportTicket;
use Modules\SupportTicket\App\Models\SupportTicketAttachment;
use Modules\SupportTicket\App\Models\SupportTicketMessage;
use Modules\User\App\Models\User;

interface SupportTicketRepositoryInterface extends CrudRepositoryInterface
{
    public function scopedQuery(?int $tenantId, ?int $customerId = null): Builder;

    public function withUnread(Builder $tickets, Model $viewer): Builder;

    public function markRead(SupportTicket $ticket, Model $viewer, int $messageId): void;

    public function detail(SupportTicket $ticket, bool $customer): SupportTicket;

    public function assertOrderOwned(int $tenantId, int $customerId, int $orderId): void;

    public function createTicket(int $tenantId, User $customer, array $attributes): SupportTicket;

    public function saveTicket(SupportTicket $ticket): void;

    public function addMessage(SupportTicket $ticket, array $attributes): SupportTicketMessage;

    public function addAttachment(SupportTicket $ticket, array $attributes): void;

    public function hasStoredAttachment(string $disk, string $path): bool;

    public function attachment(SupportTicket $ticket, int $attachmentId, bool $customer): SupportTicketAttachment;

    public function assignee(?string $type, int $id, ?int $tenantId): ?Model;

    public function legacyCustomer(int $tenantId, int $customerId): bool;

    public function orderLinks(SupportTicket $ticket): Collection;

    public function legacyOrders(int $customerId, Collection $links): Collection;

    public function routeChildren(SupportTicket $ticket, int $tenantId): void;

    public function unrouted(): Builder;

    public function missingClocks(): Builder;

    public function overdueTickets(): Collection;

    public function lockOpenTicket(int $tenantId, int $ticketId): ?SupportTicket;
}
